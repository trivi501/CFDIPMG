<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AutofacturaApiTest extends TestCase
{
    use RefreshDatabase;

    private string $llave;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.pagos.base_url' => 'https://pagos.test',
            'services.pagos.token' => 'token',
            'services.facturapi.base_url' => 'https://www.facturapi.io/v2',
        ]);
        Carbon::setTestNow(Carbon::create(2026, 11, 20, 12, 0, 0, 'America/Mexico_City'));

        $this->llave = ApiClient::generate('Portal de autofacturación')['plainTextKey'];
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $cambios
     * @return array<string, mixed>
     */
    private function pago(array $cambios = []): array
    {
        return [
            'folio' => 'PAG-000100',
            'fecha' => '2026-11-18 10:30:00',
            'estatus' => 'pagado',
            'descripcion' => 'Pago predial urbano',
            'monto' => 1250.5,
            'formas_pago' => [
                ['forma_pago' => 'Efectivo', 'clave_sat' => '1', 'monto' => 250.5],
                ['forma_pago' => 'Tarjeta de débito', 'clave_sat' => '28', 'monto' => 1000],
            ],
            ...$cambios,
        ];
    }

    /**
     * @param  array<string, mixed>  $pago
     */
    private function fingir(array $pago, int $facturapi = 201): void
    {
        Http::fake([
            'pagos.test/api/pagos/*' => Http::response($pago),
            'www.facturapi.io/v2/customers' => Http::response(['id' => 'cus_1'], 201),
            'www.facturapi.io/v2/invoices/*/email' => Http::response(['ok' => true]),
            'www.facturapi.io/v2/invoices/*/pdf' => Http::response('%PDF-factura'),
            'www.facturapi.io/v2/invoices' => $facturapi === 201
                ? Http::response(['id' => 'inv_1', 'uuid' => 'UUID-1', 'series' => 'A', 'folio_number' => 7, 'total' => 1250.5], 201)
                : Http::response(['message' => 'El RFC no corresponde al régimen.'], $facturapi),
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function datosFiscales(array $extra = []): array
    {
        return [
            'folio' => 'PAG-000100',
            'monto' => 1250.5,
            'rfc' => 'pepj800101aaa',
            'razon_social' => 'Juan Pérez Pérez',
            'regimen' => '605',
            'codigo_postal' => '98600',
            'uso' => 'S01',
            'email' => 'juan@example.com',
            ...$extra,
        ];
    }

    private function api(string $ruta, array $datos): TestResponse
    {
        return $this->withHeaders(['X-Api-Key' => $this->llave])->postJson("/api/v1/autofactura/{$ruta}", $datos);
    }

    public function test_sin_api_key_responde_401(): void
    {
        $this->postJson('/api/v1/autofactura/consulta', ['folio' => 'PAG-000100', 'monto' => 1])->assertUnauthorized();
    }

    public function test_la_consulta_confirma_un_recibo_del_mes(): void
    {
        $this->fingir($this->pago());

        $this->api('consulta', ['folio' => 'PAG-000100', 'monto' => 1250.5])
            ->assertOk()
            ->assertJson(['folio' => 'PAG-000100', 'monto' => 1250.5, 'facturado' => false, 'puede_facturar' => true])
            ->assertJsonMissingPath('contribuyente');
    }

    public function test_un_monto_distinto_y_un_folio_inexistente_dan_el_mismo_mensaje(): void
    {
        Http::fake([
            'pagos.test/api/pagos/PAG-999999' => Http::response(['error' => 'x'], 404),
            'pagos.test/api/pagos/*' => Http::response($this->pago()),
        ]);

        $montoMal = $this->api('consulta', ['folio' => 'PAG-000100', 'monto' => 1250])->assertNotFound()->json('message');
        $folioMal = $this->api('consulta', ['folio' => 'PAG-999999', 'monto' => 1250.5])->assertNotFound()->json('message');

        $this->assertSame($montoMal, $folioMal);
    }

    public function test_un_recibo_cancelado_no_se_reconoce(): void
    {
        $this->fingir($this->pago(['estatus' => 'cancelado']));

        $this->api('consulta', ['folio' => 'PAG-000100', 'monto' => 1250.5])->assertNotFound();
    }

    public function test_un_recibo_de_otro_mes_no_se_puede_facturar(): void
    {
        $this->fingir($this->pago(['fecha' => '2026-10-31 23:00:00']));

        $this->api('consulta', ['folio' => 'PAG-000100', 'monto' => 1250.5])
            ->assertOk()
            ->assertJson(['puede_facturar' => false]);

        $this->api('facturar', $this->datosFiscales())->assertStatus(422);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'facturapi'));
    }

    public function test_factura_el_recibo_sin_iva_con_la_forma_de_pago_principal_y_lo_envia_por_correo(): void
    {
        $this->fingir($this->pago());

        $this->api('facturar', $this->datosFiscales())
            ->assertCreated()
            ->assertJson(['uuid' => 'UUID-1', 'enviada_a' => 'juan@example.com']);

        $recibo = PaymentReceipt::where('external_id', 'PAG-000100')->firstOrFail();
        $this->assertSame('invoiced', $recibo->status);
        $this->assertSame(Invoice::ORIGEN_AUTOFACTURA, Invoice::where('uuid', 'UUID-1')->value('origen'));
        $this->assertDatabaseHas('customers', ['rfc' => 'PEPJ800101AAA', 'legal_name' => 'JUAN PÉREZ PÉREZ', 'tax_system' => '605']);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://www.facturapi.io/v2/invoices'
            && $request['payment_form'] === '28'
            && $request['use'] === 'S01'
            && $request['items'][0]['product']['taxability'] === '01'
            && $request['items'][0]['product']['price'] === 1250.5);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/invoices/inv_1/email'));
    }

    public function test_factura_un_concepto_por_cuenta_con_las_claves_del_portal(): void
    {
        // Folio que no es de predial: los de predial (PAG-) llevan un solo concepto fijo.
        $this->fingir($this->pago(['folio' => 'CG-000200', 'conceptos' => [
            ['cuenta_codigo' => '4112-01', 'cuenta_descripcion' => 'Predial 2026', 'concepto' => 'Escritura 13545, volumen 412', 'cantidad' => 1, 'monto' => 1000],
            ['cuenta_codigo' => '4171-02', 'cuenta_descripcion' => '', 'concepto' => 'Recargos predial', 'cantidad' => 1, 'monto' => 250.5],
            ['cuenta_codigo' => '4999-00', 'cuenta_descripcion' => 'Cuenta en cero', 'concepto' => 'x', 'cantidad' => 1, 'monto' => 0],
        ]]));

        $this->api('consulta', ['folio' => 'CG-000200', 'monto' => 1250.5])
            ->assertOk()
            ->assertJsonPath('conceptos', [
                ['descripcion' => 'Predial 2026', 'monto' => 1000],
                ['descripcion' => 'Recargos predial', 'monto' => 250.5],
            ]);

        $this->api('facturar', $this->datosFiscales(['folio' => 'CG-000200']))->assertCreated();

        Http::assertSent(function (Request $request) {
            if ($request->url() !== 'https://www.facturapi.io/v2/invoices') {
                return false;
            }

            $productos = array_column($request['items'], 'product');

            return count($productos) === 2
                && array_column($productos, 'description') === ['Predial 2026', 'Recargos predial']
                && array_column($productos, 'price') === [1000.0, 250.5]
                && array_unique(array_column($productos, 'product_key')) === ['93161700']
                && array_unique(array_column($productos, 'unit_key')) === ['E48'];
        });
    }

    public function test_si_las_cuentas_no_suman_lo_pagado_factura_un_solo_concepto_por_el_total(): void
    {
        $this->fingir($this->pago(['folio' => 'CG-000200', 'conceptos' => [
            ['cuenta_codigo' => '4112-01', 'cuenta_descripcion' => 'Predial 2026', 'concepto' => 'Escritura 13545', 'cantidad' => 1, 'monto' => 2000],
        ]]));

        $this->api('facturar', $this->datosFiscales(['folio' => 'CG-000200']))->assertCreated();

        Http::assertSent(fn (Request $request) => $request->url() === 'https://www.facturapi.io/v2/invoices'
            && count($request['items']) === 1
            && $request['items'][0]['product']['description'] === 'Predial 2026'
            && $request['items'][0]['product']['price'] === 1250.5
            && $request['items'][0]['product']['product_key'] === '93161700'
            && $request['items'][0]['product']['unit_key'] === 'E48');
    }

    public function test_un_recibo_de_predial_se_factura_como_pago_impuesto_predial(): void
    {
        $this->fingir($this->pago(['conceptos' => [
            ['cuenta_codigo' => '4112-01', 'cuenta_descripcion' => 'Predial 2026', 'concepto' => 'Escritura 13545', 'cantidad' => 1, 'monto' => 1000],
            ['cuenta_codigo' => '4171-02', 'cuenta_descripcion' => 'Recargos predial', 'concepto' => 'x', 'cantidad' => 1, 'monto' => 250.5],
        ]]));

        $this->api('consulta', ['folio' => 'pag-000100', 'monto' => 1250.5])
            ->assertOk()
            ->assertJsonPath('concepto', 'PAGO IMPUESTO PREDIAL')
            ->assertJsonPath('conceptos', [['descripcion' => 'PAGO IMPUESTO PREDIAL', 'monto' => 1250.5]]);

        $this->api('facturar', $this->datosFiscales())->assertCreated();

        $this->assertSame('PAGO IMPUESTO PREDIAL', PaymentReceipt::where('external_id', 'PAG-000100')->value('concept'));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://www.facturapi.io/v2/invoices'
            && count($request['items']) === 1
            && $request['items'][0]['product']['description'] === 'PAGO IMPUESTO PREDIAL'
            && $request['items'][0]['product']['price'] === 1250.5);
    }

    public function test_no_se_factura_dos_veces(): void
    {
        $this->fingir($this->pago());
        $this->api('facturar', $this->datosFiscales())->assertCreated();

        $this->api('facturar', $this->datosFiscales())->assertStatus(409);
        $this->api('consulta', ['folio' => 'PAG-000100', 'monto' => 1250.5])->assertJson(['facturado' => true, 'puede_facturar' => false]);
        $this->assertSame(1, Invoice::where('status', 'valid')->count());
    }

    public function test_rechaza_un_uso_que_no_corresponde_al_regimen_y_el_rfc_generico(): void
    {
        $this->fingir($this->pago());

        $this->api('facturar', $this->datosFiscales(['uso' => 'G03']))->assertUnprocessable()->assertJsonValidationErrors('use');
        $this->api('facturar', $this->datosFiscales(['rfc' => 'XAXX010101000']))->assertUnprocessable()->assertJsonValidationErrors('rfc');

        $this->assertSame(0, Invoice::count());
    }

    public function test_si_el_sat_rechaza_no_cambia_los_datos_de_un_cliente_existente(): void
    {
        Customer::create(['legal_name' => 'JUAN PEREZ', 'rfc' => 'PEPJ800101AAA', 'tax_system' => '612', 'zip' => '98600', 'facturapi_customer_id' => 'cus_viejo']);
        $this->fingir($this->pago(), facturapi: 400);

        $this->api('facturar', $this->datosFiscales())->assertUnprocessable();

        $this->assertDatabaseHas('customers', ['rfc' => 'PEPJ800101AAA', 'legal_name' => 'JUAN PEREZ', 'tax_system' => '612', 'facturapi_customer_id' => 'cus_viejo']);
        $this->assertNotSame('invoiced', PaymentReceipt::where('external_id', 'PAG-000100')->value('status'));
    }

    public function test_solo_descarga_quien_da_el_rfc_de_la_factura(): void
    {
        $this->fingir($this->pago());
        $this->api('facturar', $this->datosFiscales())->assertCreated();

        $this->api('descargar', ['folio' => 'PAG-000100', 'monto' => 1250.5, 'rfc' => 'OTRO800101AAA', 'formato' => 'pdf'])->assertNotFound();

        $respuesta = $this->api('descargar', ['folio' => 'PAG-000100', 'monto' => 1250.5, 'rfc' => 'PEPJ800101AAA', 'formato' => 'pdf'])->assertOk();
        $this->assertSame('%PDF-factura', $respuesta->getContent());
        $this->assertStringContainsString('attachment', (string) $respuesta->headers->get('Content-Disposition'));
    }
}
