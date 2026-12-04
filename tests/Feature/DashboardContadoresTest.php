<?php

namespace Tests\Feature;

use App\Models\Apoyo;
use App\Models\Area;
use App\Models\Auditoria;
use App\Models\Beneficiario;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\PersonaApoya;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardContadoresTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(RolesAndPermissionsSeeder::class);
        // 2 de diciembre, 20:00 en Ciudad de México (3 de diciembre 02:00 UTC).
        Carbon::setTestNow('2026-12-03 02:00:00');
    }

    protected function usuario(string $rol, ?Area $area = null): User
    {
        $user = User::factory()->create(['area_id' => $area?->id]);
        $user->assignRole($rol);

        return $user;
    }

    protected function factura(float $total, string $fecha, ?string $origen = null, string $status = 'valid'): Invoice
    {
        $customer = Customer::firstOrCreate(
            ['rfc' => 'PEPJ800101AAA'],
            ['legal_name' => 'JUAN PEREZ', 'tax_system' => '605', 'zip' => '98600'],
        );

        return Invoice::create([
            'customer_id' => $customer->id,
            'total' => $total,
            'status' => $status,
            'issued_at' => $fecha,
            'origen' => $origen,
        ]);
    }

    protected function apoyo(User $user, ?Invoice $invoice): Apoyo
    {
        return Apoyo::create([
            'fecha' => '2026-12-01',
            'beneficiario_id' => Beneficiario::create(['nombre' => 'B'])->id,
            'persona_apoya_id' => PersonaApoya::create(['nombre' => 'P'])->id,
            'user_id' => $user->id,
            'area_id' => $user->area_id,
            'estatus' => $invoice ? Apoyo::ESTATUS_FACTURADO : Apoyo::ESTATUS_PREPARADO,
            'invoice_id' => $invoice?->id,
        ]);
    }

    /** @return array<string, mixed> */
    protected function props(User $user): array
    {
        $props = [];
        $this->actingAs($user)->get('/dashboard')->assertOk()->assertInertia(function ($page) use (&$props) {
            $props = $page->toArray()['props'];
        });

        return $props;
    }

    public function test_cuenta_las_facturas_del_portal_de_autofactura_por_dia_mes_y_total(): void
    {
        $this->factura(100, '2026-12-03 01:00:00', Invoice::ORIGEN_AUTOFACTURA); // hoy (2 dic local)
        $this->factura(200, '2026-12-01 18:00:00', Invoice::ORIGEN_AUTOFACTURA); // este mes
        $this->factura(300, '2026-11-15 18:00:00', Invoice::ORIGEN_AUTOFACTURA); // mes pasado
        $this->factura(400, '2026-12-01 03:00:00', Invoice::ORIGEN_AUTOFACTURA); // 30 nov local
        $this->factura(500, '2026-12-02 18:00:00', Invoice::ORIGEN_AUTOFACTURA, 'canceled');
        $this->factura(999, '2026-12-02 18:00:00'); // hecha en el sistema

        $autofactura = $this->props($this->usuario('Facturación'))['autofactura'];

        $this->assertSame(1, $autofactura['hoy']);
        $this->assertSame(2, $autofactura['esteMes']);
        $this->assertEquals(300, $autofactura['montoMes']);
        $this->assertSame(4, $autofactura['total']);
        $this->assertCount(5, $autofactura['recientes']);
        $this->assertNotContains(999.0, array_map(fn ($f) => (float) $f['total'], $autofactura['recientes']));
    }

    public function test_quien_no_ve_facturas_no_recibe_el_panel_de_autofactura(): void
    {
        $props = $this->props($this->usuario('Apoyos'));

        $this->assertNull($props['autofactura']);
        $this->assertNotNull($props['apoyos']);
    }

    public function test_cuenta_las_facturas_de_apoyos_que_el_usuario_ve_una_vez_cada_una(): void
    {
        $social = Area::create(['nombre' => 'Desarrollo Social', 'tipo' => 'secretaria']);
        $obras = Area::create(['nombre' => 'Obras', 'tipo' => 'secretaria']);
        $ana = $this->usuario('Apoyos', $social);
        $pepe = $this->usuario('Apoyos', $obras);

        $compartida = $this->factura(1000, '2026-12-01 18:00:00');
        $this->apoyo($ana, $compartida);
        $this->apoyo($ana, $compartida);
        $this->apoyo($ana, $this->factura(500, '2026-11-10 18:00:00'));
        $this->apoyo($ana, $this->factura(700, '2026-12-01 18:00:00', status: 'canceled'));
        $this->apoyo($ana, null);
        $this->apoyo($pepe, $this->factura(200, '2026-12-01 18:00:00'));

        $this->assertSame(['emitidas' => 2, 'esteMes' => 1, 'monto' => 1500], $this->props($ana)['apoyos']);
        $this->assertSame(['emitidas' => 1, 'esteMes' => 1, 'monto' => 200], $this->props($pepe)['apoyos']);
        $this->assertSame(3, $this->props($this->usuario('Facturación'))['apoyos']['emitidas']);
        $this->assertNull($this->props(User::factory()->create())['apoyos']);
    }

    public function test_la_lista_de_facturas_filtra_las_del_portal(): void
    {
        $this->factura(100, '2026-12-01 18:00:00', Invoice::ORIGEN_AUTOFACTURA);
        $this->factura(200, '2026-12-01 18:00:00');

        $this->actingAs($this->usuario('Facturación'))->get('/invoices?origen=autofactura')->assertInertia(
            fn ($page) => $page->where('invoices.total', 1)
                ->where('invoices.data.0.origen', 'autofactura')
                ->where('filters.origen', 'autofactura')
        );
    }

    public function test_la_migracion_marca_las_facturas_que_el_portal_dio_de_alta(): void
    {
        $portal = $this->factura(100, '2026-12-01 18:00:00');
        $sistema = $this->factura(200, '2026-12-01 18:00:00');
        DB::table('invoices')->update(['origen' => null]);
        Auditoria::query()->delete();

        DB::table('auditoria')->insert([
            ['accion' => 'alta', 'tabla' => 'invoices', 'auditable_id' => (string) $portal->id, 'origen' => 'POST /api/v1/autofactura/facturar', 'created_at' => now()],
            ['accion' => 'alta', 'tabla' => 'invoices', 'auditable_id' => (string) $sistema->id, 'origen' => 'POST /receipts/5/invoice (receipts.invoice.store)', 'created_at' => now()],
        ]);

        $migracion = require database_path('migrations/2026_12_03_090000_add_origen_to_invoices_table.php');
        $migracion->down();
        $migracion->up();

        $this->assertSame(Invoice::ORIGEN_AUTOFACTURA, $portal->refresh()->origen);
        $this->assertNull($sistema->refresh()->origen);
    }
}
