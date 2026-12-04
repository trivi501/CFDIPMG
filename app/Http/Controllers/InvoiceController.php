<?php

namespace App\Http\Controllers;

use App\Models\Auditoria;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Services\Facturapi\FacturapiClient;
use App\Services\InvoiceService;
use App\Support\ImpuestosFactura;
use App\Support\UsoCfdi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;
use ZipArchive;

class InvoiceController extends Controller
{
    /**
     * Tope de facturas por ZIP según lo que lleva: cada archivo es una petición a Facturapi (los PDF
     * tardan más) y el servidor corta la respuesta a los 5 minutos.
     */
    public const MAX_POR_FORMATO = ['xml' => 200, 'pdf' => 100, 'ambos' => 100];

    public function index(Request $request): Response
    {
        $invoices = Invoice::with('customer:id,legal_name,rfc')
            ->when($request->string('status')->toString(), fn ($query, $status) => $query->where('status', $status))
            ->when($request->query('origen') === Invoice::ORIGEN_AUTOFACTURA, fn ($query) => $query->where('origen', Invoice::ORIGEN_AUTOFACTURA))
            ->when($request->string('search')->trim()->toString(), function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('uuid', 'like', "%{$search}%")
                        ->orWhere('folio', 'like', "%{$search}%")
                        ->orWhere('series', 'like', "%{$search}%")
                        ->orWhere('receptor_nombre', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($query) => $query
                            ->where('legal_name', 'like', "%{$search}%")
                            ->orWhere('rfc', 'like', "%{$search}%"));
                });
            })
            ->latest('issued_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('invoices/index', [
            'invoices' => $invoices,
            'filters' => $request->only('status', 'search', 'origen'),
            'maxPorFormato' => self::MAX_POR_FORMATO,
        ]);
    }

    /**
     * ZIP con el XML, el PDF o ambos de las facturas marcadas en la lista. Las que no están
     * timbradas (fallidas) se omiten, y si Facturapi no entrega algún archivo se anota en
     * ERRORES.txt en vez de abortar todo.
     */
    public function xmls(Request $request, FacturapiClient $facturapi): BinaryFileResponse|HttpResponse
    {
        $formato = $request->input('formato', 'xml');
        $formato = is_string($formato) && isset(self::MAX_POR_FORMATO[$formato]) ? $formato : 'xml';

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_POR_FORMATO[$formato]],
            'ids.*' => ['integer'],
        ], [
            'ids.max' => 'Puedes descargar máximo :max facturas a la vez en este formato.',
        ]);

        $extensiones = match ($formato) {
            'pdf' => ['pdf'],
            'ambos' => ['xml', 'pdf'],
            default => ['xml'],
        };

        $invoices = Invoice::whereIn('id', $data['ids'])
            ->whereNotNull('facturapi_invoice_id')
            ->whereNotNull('uuid')
            ->get();

        if ($invoices->isEmpty()) {
            return response('Ninguna de las facturas seleccionadas tiene XML ni PDF (solo las timbradas los tienen).', 404);
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'facturas-zip');

        if ($zipPath === false) {
            abort(500, 'No se pudo preparar el archivo ZIP.');
        }

        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::OVERWRITE);
        $errores = [];

        foreach ($invoices as $invoice) {
            $base = trim(($invoice->series ?? '').($invoice->folio ?? '').'-'.$invoice->uuid, '-');

            foreach ($extensiones as $extension) {
                $nombre = "{$base}.{$extension}";

                try {
                    $archivo = $extension === 'pdf'
                        ? $facturapi->downloadPdf((string) $invoice->facturapi_invoice_id)
                        : $facturapi->downloadXml((string) $invoice->facturapi_invoice_id);
                    $zip->addFromString($nombre, $archivo->body());
                } catch (Throwable $e) {
                    Log::warning('No se pudo descargar un archivo de la factura', ['invoice_id' => $invoice->id, 'archivo' => $extension, 'error' => $e->getMessage()]);
                    $errores[] = "{$nombre}: {$e->getMessage()}";
                }
            }
        }

        if ($errores !== []) {
            $zip->addFromString('ERRORES.txt', "No se pudieron descargar estos archivos:\n\n".implode("\n", $errores)."\n");
        }

        $zip->close();

        $sufijo = ['xml' => 'xml', 'pdf' => 'pdf', 'ambos' => 'xml-pdf'][$formato];

        // Una sola factura (botón del detalle): el ZIP lleva su folio en el nombre.
        $nombreZip = $invoices->count() === 1
            ? 'factura-'.trim(($invoices->first()->series ?? '').($invoices->first()->folio ?? $invoices->first()->uuid ?? ''))."-{$sufijo}.zip"
            : "facturas-{$sufijo}-".now('America/Mexico_City')->format('Y-m-d').'.zip';

        return response()->download($zipPath, $nombreZip)->deleteFileAfterSend();
    }

    /**
     * Form to generate an "open" invoice: one with no underlying registered
     * payment receipt, for when a payment wasn't captured in any source system.
     */
    public function create(): Response
    {
        return Inertia::render('invoices/create', [
            'customers' => Customer::orderBy('legal_name')->get(['id', 'legal_name', 'rfc', 'tax_system']),
            'products' => Product::where('is_active', true)->orderBy('description')->get(),
            'clavesSat' => ClaveSatController::paraFacturar(),
        ]);
    }

    public function store(Request $request, InvoiceService $invoiceService): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.sat_product_key' => ['required', 'string', 'max:8'],
            'items.*.sat_unit_key' => ['required', 'string', 'max:3'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'payment_form' => ['required', 'string', 'max:2'],
            'payment_method' => ['required', 'in:PUE,PPD'],
            'use' => ['required', 'string', 'max:4'],
            ...ImpuestosFactura::reglas(),
        ]);

        $customer = Customer::query()->where('id', $data['customer_id'])->firstOrFail();

        UsoCfdi::validar($data['use'], $customer->tax_system);

        $invoice = $invoiceService->generate(null, $customer, $data['items'], [
            'payment_form' => $data['payment_form'],
            'payment_method' => $data['payment_method'],
            'use' => $data['use'],
            ...ImpuestosFactura::desde($request, ivaPorDefecto: true),
        ]);

        if ($invoice->status === 'failed') {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Error al facturar: '.$invoice->error_message]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Factura generada correctamente.']);

        return to_route('invoices.show', $invoice);
    }

    public function show(Invoice $invoice): Response
    {
        return Inertia::render('invoices/show', [
            'invoice' => $invoice->load('customer', 'paymentReceipt', 'sourceReceipts'),
        ]);
    }

    public function pdf(Invoice $invoice, FacturapiClient $facturapi): HttpResponse
    {
        $response = $facturapi->downloadPdf($invoice->facturapi_invoice_id);

        return response($response->body(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="factura-'.$invoice->folio.'.pdf"',
        ]);
    }

    public function xml(Invoice $invoice, FacturapiClient $facturapi): HttpResponse
    {
        $response = $facturapi->downloadXml($invoice->facturapi_invoice_id);

        return response($response->body(), 200, [
            'Content-Type' => 'application/xml',
            'Content-Disposition' => 'attachment; filename="factura-'.$invoice->folio.'.xml"',
        ]);
    }

    /** Máximo de destinatarios por envío. */
    public const MAX_CORREOS = 10;

    /**
     * Envía por correo el PDF y el XML de la factura (lo hace Facturapi). Se puede guardar el
     * correo en el cliente si no tenía, y el envío queda en la bitácora con sus destinatarios.
     */
    public function email(Request $request, Invoice $invoice, FacturapiClient $facturapi): RedirectResponse
    {
        if ($invoice->status !== 'valid' || $invoice->facturapi_invoice_id === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se pueden enviar facturas vigentes.']);

            return back();
        }

        // Los correos llegan como texto separado por comas, punto y coma o espacios.
        $request->merge([
            'emails' => collect(preg_split('/[\s,;]+/', (string) $request->input('emails')) ?: [])
                ->filter()
                ->unique()
                ->values()
                ->all(),
        ]);

        $data = $request->validate([
            'emails' => ['required', 'array', 'min:1', 'max:'.self::MAX_CORREOS],
            'emails.*' => ['email'],
            'guardar_en_cliente' => ['sometimes', 'boolean'],
        ], [
            'emails.required' => 'Escribe al menos un correo.',
            'emails.max' => 'Puedes enviar a máximo '.self::MAX_CORREOS.' correos a la vez.',
            'emails.*.email' => '":input" no es un correo válido.',
        ]);

        try {
            $facturapi->sendInvoiceByEmail($invoice->facturapi_invoice_id, $data['emails']);
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar la factura por correo', ['invoice_id' => $invoice->id, 'error' => $e->getMessage()]);
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Facturapi no pudo enviar el correo: '.$e->getMessage()]);

            return back();
        }

        $customer = $invoice->customer;

        if (($data['guardar_en_cliente'] ?? false) && $customer !== null && blank($customer->email)) {
            $customer->update(['email' => $data['emails'][0]]);
        }

        Auditoria::escribir([
            'accion' => 'envío',
            'tabla' => 'invoices',
            'auditable_id' => $invoice->id,
            'descripcion' => 'Factura enviada por correo '.trim(($invoice->series ?? '').' '.($invoice->folio ?? $invoice->uuid ?? '')),
            'despues' => ['para' => implode(', ', $data['emails'])],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Factura enviada a '.implode(', ', $data['emails']).'.']);

        return back();
    }

    public function cancel(Invoice $invoice, InvoiceService $invoiceService): RedirectResponse
    {
        if ($invoice->status !== 'valid') {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Solo se pueden cancelar facturas vigentes.']);

            return back();
        }

        $invoiceService->cancel($invoice);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Factura cancelada.']);

        return to_route('invoices.show', $invoice);
    }
}
