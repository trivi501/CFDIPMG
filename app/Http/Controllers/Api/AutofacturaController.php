<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Autofactura\AutofacturaException;
use App\Services\Autofactura\AutofacturaService;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * API para el portal público de autofacturación (proyecto aparte). Autenticada con X-Api-Key.
 */
class AutofacturaController extends Controller
{
    public function __construct(protected AutofacturaService $autofactura) {}

    public function consulta(Request $request): JsonResponse
    {
        $datos = $request->validate($this->reglasRecibo());

        return $this->responder(fn () => response()->json(
            $this->autofactura->consultar($datos['folio'], (float) $datos['monto'])
        ));
    }

    public function facturar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            ...$this->reglasRecibo(),
            'rfc' => ['required', 'string', 'regex:/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/iu', Rule::notIn([Customer::RFC_PUBLICO_GENERAL, 'XEXX010101000'])],
            'razon_social' => ['required', 'string', 'max:255'],
            'regimen' => ['required', 'string', 'size:3'],
            'codigo_postal' => ['required', 'digits:5'],
            'uso' => ['required', 'string', 'max:4'],
            'email' => ['required', 'email:rfc', 'max:255'],
        ], [
            'rfc.regex' => 'El RFC no tiene un formato válido.',
            'rfc.not_in' => 'Para facturar con RFC genérico no hace falta este portal.',
        ]);

        return $this->responder(function () use ($datos) {
            $invoice = $this->autofactura->facturar($datos['folio'], (float) $datos['monto'], $datos);

            return response()->json([
                'uuid' => $invoice->uuid,
                'serie' => $invoice->series,
                'folio_factura' => $invoice->folio,
                'total' => (float) $invoice->total,
                'enviada_a' => $datos['email'],
            ], 201);
        });
    }

    public function descargar(Request $request): JsonResponse|Response
    {
        $datos = $request->validate([
            ...$this->reglasRecibo(),
            'rfc' => ['required', 'string', 'max:13'],
            'formato' => ['required', 'in:pdf,xml'],
        ]);

        return $this->responder(function () use ($datos) {
            $archivo = $this->autofactura->descargar($datos['folio'], (float) $datos['monto'], $datos['rfc'], $datos['formato']);

            return response($archivo['contenido'], 200, [
                'Content-Type' => $archivo['tipo'],
                'Content-Disposition' => 'attachment; filename="'.$archivo['nombre'].'"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        });
    }

    /**
     * @return array<string, list<string>>
     */
    protected function reglasRecibo(): array
    {
        return [
            'folio' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
            'monto' => ['required', 'numeric', 'gt:0', 'max:99999999'],
        ];
    }

    /**
     * @template T of JsonResponse|Response
     *
     * @param  Closure(): T  $accion
     * @return T|JsonResponse
     */
    protected function responder(Closure $accion): JsonResponse|Response
    {
        try {
            return $accion();
        } catch (AutofacturaException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status);
        }
    }
}
