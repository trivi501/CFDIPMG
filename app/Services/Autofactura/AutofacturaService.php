<?php

namespace App\Services\Autofactura;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Services\Facturapi\FacturapiClient;
use App\Services\InvoiceService;
use App\Services\Pagos\PagosClient;
use App\Support\UsoCfdi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Autofacturación del portal público: el contribuyente prueba que el recibo es suyo con el folio
 * y el monto exacto, y solo puede facturarlo dentro del mismo mes del pago (después ya entró en la
 * factura global).
 */
class AutofacturaService
{
    private const ZONA = 'America/Mexico_City';

    // Mismo mensaje si el folio no existe o el monto no coincide, para no revelar qué folios existen.
    private const NO_COINCIDE = 'El folio o el monto no coinciden con ningún recibo pagado.';

    public function __construct(
        protected PagosClient $pagos,
        protected InvoiceService $invoices,
        protected FacturapiClient $facturapi,
    ) {}

    /**
     * `conceptos` son los mismos que llevará la factura, para que el contribuyente vea qué va a facturar.
     *
     * @return array{folio: string, fecha: string|null, monto: float, concepto: string|null, conceptos: list<array{descripcion: string, monto: float}>, facturado: bool, puede_facturar: bool, motivo: string|null}
     */
    public function consultar(string $folio, float $monto): array
    {
        $pago = $this->pagoVerificado($folio, $monto);
        $recibo = $this->recibo($folio);
        $facturado = $recibo?->status === 'invoiced';
        $motivo = $facturado ? 'Este recibo ya fue facturado.' : $this->motivoFueraDePlazo($pago);

        return [
            'folio' => $folio,
            'fecha' => $pago['fecha'] ?? null,
            'monto' => (float) $pago['monto'],
            'concepto' => PaymentReceipt::conceptoDelPago($folio, $pago['descripcion'] ?? null),
            'conceptos' => array_map(
                fn (array $linea) => ['descripcion' => $linea['description'], 'monto' => $linea['unit_price']],
                $this->conceptos($pago, $folio, avisar: false),
            ),
            'facturado' => $facturado,
            'puede_facturar' => $motivo === null,
            'motivo' => $motivo,
        ];
    }

    /**
     * @param  array{rfc: string, razon_social: string, regimen: string, codigo_postal: string, uso: string, email: string}  $fiscales
     */
    public function facturar(string $folio, float $monto, array $fiscales): Invoice
    {
        // Evita dos facturas del mismo recibo si el contribuyente da doble clic o abre dos pestañas.
        $candado = Cache::lock("autofactura:{$folio}", 60);

        if (! $candado->get()) {
            throw new AutofacturaException('Ya se está facturando este recibo. Espera unos segundos.', 409);
        }

        try {
            $pago = $this->pagoVerificado($folio, $monto);

            if ($this->recibo($folio)?->status === 'invoiced') {
                throw new AutofacturaException('Este recibo ya fue facturado. Puedes descargar la factura con tu RFC.', 409);
            }

            if ($motivo = $this->motivoFueraDePlazo($pago)) {
                throw new AutofacturaException($motivo);
            }

            UsoCfdi::validar($fiscales['uso'], $fiscales['regimen']);

            $recibo = $this->reciboDesdePago($folio, $pago);

            return $this->timbrar($recibo, $pago, $fiscales);
        } finally {
            $candado->release();
        }
    }

    /**
     * @return array{contenido: string, nombre: string, tipo: string}
     */
    public function descargar(string $folio, float $monto, string $rfc, string $formato): array
    {
        $this->pagoVerificado($folio, $monto);
        $invoice = $this->recibo($folio)?->invoice;

        // El RFC debe ser el de la factura: así nadie descarga los datos fiscales de otro.
        if ($invoice === null || $invoice->status !== 'valid' || strtoupper($invoice->customer->rfc) !== strtoupper($rfc)) {
            throw new AutofacturaException('No hay una factura de este recibo con ese RFC.', 404);
        }

        $respuesta = $formato === 'pdf'
            ? $this->facturapi->downloadPdf($invoice->facturapi_invoice_id)
            : $this->facturapi->downloadXml($invoice->facturapi_invoice_id);

        return [
            'contenido' => $respuesta->body(),
            'nombre' => "factura-{$folio}.{$formato}",
            'tipo' => $formato === 'pdf' ? 'application/pdf' : 'application/xml',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function pagoVerificado(string $folio, float $monto): array
    {
        try {
            $pago = $this->pagos->find($folio);
        } catch (ConnectionException) {
            throw new AutofacturaException('El sistema de cobro no responde. Intenta más tarde.', 503);
        } catch (RequestException $exception) {
            throw $exception->response->status() === 409
                ? new AutofacturaException('Este folio necesita revisión. Acude a Tesorería para facturarlo.', 409)
                : new AutofacturaException('El sistema de cobro no responde. Intenta más tarde.', 503);
        }

        if ($pago === null || ($pago['estatus'] ?? null) !== 'pagado' || abs((float) ($pago['monto'] ?? 0) - $monto) > 0.009) {
            throw new AutofacturaException(self::NO_COINCIDE, 404);
        }

        return $pago;
    }

    /**
     * @param  array<string, mixed>  $pago
     */
    protected function motivoFueraDePlazo(array $pago): ?string
    {
        try {
            $fecha = Carbon::parse((string) ($pago['fecha'] ?? ''), self::ZONA);
        } catch (Throwable) {
            return 'No se pudo leer la fecha del recibo. Acude a Tesorería para facturarlo.';
        }

        if ($fecha->format('Y-m') !== Carbon::now(self::ZONA)->format('Y-m')) {
            return 'Solo se pueden autofacturar recibos del mes en curso. Para un recibo de otro mes acude a Tesorería.';
        }

        return null;
    }

    protected function recibo(string $folio): ?PaymentReceipt
    {
        return PaymentReceipt::where('source_system', PaymentReceipt::SOURCE_PAGOS_MUNICIPALES)
            ->where('external_id', $folio)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $pago
     */
    protected function reciboDesdePago(string $folio, array $pago): PaymentReceipt
    {
        return PaymentReceipt::firstOrCreate(
            ['source_system' => PaymentReceipt::SOURCE_PAGOS_MUNICIPALES, 'external_id' => $folio],
            [
                'customer_payload' => $pago,
                'amount' => $pago['monto'],
                'currency' => 'MXN',
                'concept' => PaymentReceipt::conceptoDelPago($folio, $pago['descripcion'] ?? null),
                'payment_method' => $pago['formas_pago'][0]['forma_pago'] ?? null,
                'payment_date' => $pago['fecha'] ?? null,
                'status' => 'pending',
                'received_at' => now(),
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $pago
     * @param  array{rfc: string, razon_social: string, regimen: string, codigo_postal: string, uso: string, email: string}  $fiscales
     */
    protected function timbrar(PaymentReceipt $recibo, array $pago, array $fiscales): Invoice
    {
        $rfc = strtoupper($fiscales['rfc']);
        $datos = [
            'legal_name' => mb_strtoupper(trim($fiscales['razon_social'])),
            'tax_system' => $fiscales['regimen'],
            'zip' => $fiscales['codigo_postal'],
            'email' => $fiscales['email'],
        ];

        $cliente = Customer::firstOrNew(['rfc' => $rfc]);
        $anterior = $cliente->exists ? $cliente->only(['legal_name', 'tax_system', 'zip', 'email', 'facturapi_customer_id']) : null;
        $cambio = ! $cliente->exists || $cliente->only(array_keys($datos)) !== $datos;

        if ($cambio) {
            // Datos nuevos: se vuelve a dar de alta en Facturapi con lo que capturó el contribuyente.
            $cliente->fill([...$datos, 'facturapi_customer_id' => null])->save();
        }

        $invoice = $this->invoices->generate($recibo, $cliente, $this->conceptos($pago, $recibo->external_id), [
            'payment_form' => $this->formaDePago($pago),
            'payment_method' => 'PUE',
            'use' => $fiscales['uso'],
            'iva' => false,
            'origen' => Invoice::ORIGEN_AUTOFACTURA,
        ]);

        if ($invoice->status !== 'valid') {
            // Lo capturado desde el portal no debe quedarse en un cliente que ya existía si no timbró.
            if ($anterior !== null && $cambio) {
                $cliente->fill($anterior)->save();
            }

            throw new AutofacturaException('El SAT rechazó la factura: '.($invoice->error_message ?? 'revisa tus datos fiscales.'), 422);
        }

        try {
            $this->facturapi->sendInvoiceByEmail($invoice->facturapi_invoice_id, [$fiscales['email']]);
        } catch (Throwable $exception) {
            report($exception);
        }

        return $invoice;
    }

    /**
     * Los recibos de predial (folio PAG-…) llevan un solo concepto, PAGO IMPUESTO PREDIAL, por el total.
     * Los demás, un concepto por cada cuenta contable del recibo, con el nombre de la cuenta y las mismas
     * claves SAT. Si las cuentas no suman lo pagado (p. ej. por un descuento), un solo concepto por el
     * total del recibo, para que la factura nunca ampare un monto distinto del cobrado.
     *
     * @param  array<string, mixed>  $pago
     * @param  bool  $avisar  deja en el log cuando las cuentas no suman lo pagado (solo al timbrar)
     * @return list<array{description: string, sat_product_key: string, sat_unit_key: string, quantity: float, unit_price: float}>
     */
    protected function conceptos(array $pago, string $folio, bool $avisar = true): array
    {
        $claves = [
            'sat_product_key' => (string) config('services.autofactura.clave_producto'),
            'sat_unit_key' => (string) config('services.autofactura.clave_unidad'),
            'quantity' => 1.0,
        ];
        $total = round((float) $pago['monto'], 2);

        if (PaymentReceipt::esPredial($folio)) {
            return [['description' => PaymentReceipt::CONCEPTO_PREDIAL, ...$claves, 'unit_price' => $total]];
        }

        $lineas = [];

        foreach (is_array($pago['conceptos'] ?? null) ? $pago['conceptos'] : [] as $cuenta) {
            $monto = is_array($cuenta) ? round((float) ($cuenta['monto'] ?? 0), 2) : 0.0;

            if ($monto <= 0) {
                continue;
            }

            $nombre = trim((string) ($cuenta['cuenta_descripcion'] ?? ''))
                ?: trim((string) ($cuenta['concepto'] ?? ''))
                ?: trim((string) ($cuenta['cuenta_codigo'] ?? ''))
                ?: 'Pago';
            $lineas[] = ['description' => mb_substr($nombre, 0, 1000), ...$claves, 'unit_price' => $monto];
        }

        if ($lineas !== [] && abs(array_sum(array_column($lineas, 'unit_price')) - $total) < 0.005) {
            return $lineas;
        }

        if ($lineas !== [] && $avisar) {
            logger()->warning('Autofactura: las cuentas del recibo no suman lo pagado; se factura en un solo concepto.', [
                'folio' => $folio,
                'monto' => $total,
                'suma_cuentas' => array_sum(array_column($lineas, 'unit_price')),
            ]);
        }

        // Sin desglose que cuadre: un solo concepto con los nombres de las cuentas (o la descripción del pago si no hay cuentas).
        $nombres = implode(', ', array_unique(array_column($lineas, 'description')));

        return [[
            'description' => mb_substr($nombres !== '' ? $nombres : trim(($pago['descripcion'] ?? 'Pago').' · Recibo '.$folio), 0, 1000),
            ...$claves,
            'unit_price' => $total,
        ]];
    }

    /**
     * La forma con la que se pagó la mayor parte del recibo; 01 (efectivo) si el sistema de cobro no la trae.
     *
     * @param  array<string, mixed>  $pago
     */
    protected function formaDePago(array $pago): string
    {
        $clave = null;
        $mayor = -1.0;

        foreach (is_array($pago['formas_pago'] ?? null) ? $pago['formas_pago'] : [] as $forma) {
            if (is_array($forma) && (float) ($forma['monto'] ?? 0) > $mayor) {
                $mayor = (float) ($forma['monto'] ?? 0);
                $clave = $forma['clave_sat'] ?? null;
            }
        }

        return is_scalar($clave) && $clave !== '' ? str_pad((string) $clave, 2, '0', STR_PAD_LEFT) : '01';
    }
}
