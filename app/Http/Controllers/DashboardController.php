<?php

namespace App\Http\Controllers;

use App\Models\Apoyo;
use App\Models\Area;
use App\Models\Invoice;
use App\Models\PaymentReceipt;
use App\Models\PersonaApoya;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public const PERIODOS = ['mes', 'anio', '12m', 'todo'];

    /** Las fechas se guardan en UTC; los meses se cuentan en hora local. */
    public const ZONA = 'America/Mexico_City';

    /** Barras como máximo en la gráfica por persona que apoya; el resto se suma en "Otras". */
    public const MAX_BARRAS = 12;

    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $periodo = in_array($request->query('periodo'), self::PERIODOS, true) ? (string) $request->query('periodo') : 'anio';

        // Los meses y los días se cuentan en hora local; en la base las fechas están en UTC.
        $ahora = CarbonImmutable::now(self::ZONA);
        $inicioMes = $ahora->startOfMonth()->utc();
        $inicioDia = $ahora->startOfDay()->utc();
        $vigentesDelMes = fn () => Invoice::where('status', 'valid')->where('issued_at', '>=', $inicioMes);

        return Inertia::render('dashboard', [
            'stats' => [
                'pendingReceipts' => PaymentReceipt::where('status', 'pending')->count(),
                'invoicedThisMonth' => $vigentesDelMes()->count(),
                'failedReceipts' => PaymentReceipt::where('status', 'failed')->count(),
                'totalAmountThisMonth' => $vigentesDelMes()->sum('total'),
            ],
            'recentInvoices' => Invoice::with('customer')
                ->latest('issued_at')
                ->take(5)
                ->get(),
            'apoyos' => $user->can('apoyos.view') ? $this->facturasDeApoyos($user, $inicioMes) : null,
            'autofactura' => $user->can('invoices.view') ? $this->autofactura($inicioMes, $inicioDia) : null,
            'graficas' => $user->can('apoyos.view') ? $this->graficas($user, $periodo, $request->integer('area') ?: null) : null,
        ]);
    }

    /**
     * Contador de facturas vigentes emitidas a partir de apoyos que el usuario puede ver. Una
     * factura que ampara varios apoyos cuenta una vez.
     *
     * @return array{emitidas: int, esteMes: int, monto: float}
     */
    protected function facturasDeApoyos(User $user, CarbonImmutable $inicioMes): array
    {
        $vigentes = fn () => Invoice::where('status', 'valid')
            ->whereIn('id', Apoyo::query()->visiblePara($user)->whereNotNull('invoice_id')->select('invoice_id'));

        return [
            'emitidas' => $vigentes()->count(),
            'esteMes' => $vigentes()->where('issued_at', '>=', $inicioMes)->count(),
            'monto' => round((float) $vigentes()->sum('total'), 2),
        ];
    }

    /**
     * Facturas que los contribuyentes timbran solos desde el portal público de autofacturación.
     *
     * @return array<string, mixed>
     */
    protected function autofactura(CarbonImmutable $inicioMes, CarbonImmutable $inicioDia): array
    {
        $vigentes = fn () => Invoice::where('origen', Invoice::ORIGEN_AUTOFACTURA)->where('status', 'valid');

        return [
            'hoy' => $vigentes()->where('issued_at', '>=', $inicioDia)->count(),
            'esteMes' => $vigentes()->where('issued_at', '>=', $inicioMes)->count(),
            'montoMes' => round((float) $vigentes()->where('issued_at', '>=', $inicioMes)->sum('total'), 2),
            'total' => $vigentes()->count(),
            'recientes' => Invoice::with('customer:id,legal_name,rfc')
                ->where('origen', Invoice::ORIGEN_AUTOFACTURA)
                ->latest('issued_at')
                ->latest('id')
                ->take(6)
                ->get(['id', 'customer_id', 'receptor_nombre', 'series', 'folio', 'status', 'total', 'issued_at']),
        ];
    }

    /**
     * Facturas de apoyos (timbradas y vigentes) por área, por usuario en las áreas privadas
     * (Cabildo), por persona que apoya y por mes. Cada quien ve solo lo que puede ver en Apoyos, y
     * todo se puede acotar a una sola área (secretaría o regiduría).
     *
     * @return array<string, mixed>
     */
    protected function graficas(User $user, string $periodo, ?int $areaElegida = null): array
    {
        $ahora = CarbonImmutable::now(self::ZONA);
        $desde = match ($periodo) {
            'mes' => $ahora->startOfMonth(),
            'anio' => $ahora->startOfYear(),
            '12m' => $ahora->startOfMonth()->subMonths(11),
            default => null,
        };

        $apoyos = Apoyo::query()
            ->visiblePara($user)
            ->join('invoices', 'invoices.id', '=', 'apoyos.invoice_id')
            ->where('invoices.status', 'valid')
            ->whereNotNull('invoices.issued_at')
            ->get(['apoyos.area_id', 'apoyos.user_id', 'apoyos.persona_apoya_id', 'apoyos.invoice_id', 'invoices.total', 'invoices.issued_at'])
            ->map(fn (Apoyo $fila) => [
                'area_id' => $fila->area_id === null ? null : (int) $fila->area_id,
                'user_id' => $fila->user_id === null ? null : (int) $fila->user_id,
                'persona_id' => (int) $fila->persona_apoya_id,
                'invoice_id' => (int) $fila->invoice_id,
                'total' => (float) $fila->getAttribute('total'),
                'fecha' => CarbonImmutable::parse((string) $fila->getAttribute('issued_at'), 'UTC')->setTimezone(self::ZONA),
            ]);

        // Las áreas que se pueden elegir son las que tienen facturas que el usuario ve.
        $areas = Area::whereIn('id', $apoyos->pluck('area_id')->filter()->unique())->orderBy('nombre')->get(['id', 'nombre', 'privada'])->keyBy('id');
        $areaElegida = $areas->has($areaElegida) ? $areaElegida : null;

        if ($areaElegida !== null) {
            $apoyos = $apoyos->where('area_id', $areaElegida)->values();
        }

        // Una factura puede venir de varios apoyos; se cuenta una vez.
        $filas = $apoyos->unique('invoice_id')->values();
        $enPeriodo = $desde === null ? $filas : $filas->filter(fn (array $fila) => $fila['fecha']->greaterThanOrEqualTo($desde))->values();
        $usuarios = User::whereIn('id', $filas->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        $porArea = $enPeriodo
            ->groupBy(fn (array $fila) => $fila['area_id'] ?? 0)
            ->map(fn (Collection $grupo, int $areaId) => [
                'id' => $areaId,
                'nombre' => $areas->get($areaId)->nombre ?? 'Sin área',
                ...$this->resumen($grupo),
            ])
            ->sortByDesc('monto')
            ->values();

        $porUsuario = $areas
            ->filter(fn (Area $area) => $area->privada)
            ->map(fn (Area $area) => [
                'id' => $area->id,
                'nombre' => $area->nombre,
                'usuarios' => $enPeriodo
                    ->where('area_id', $area->id)
                    ->groupBy(fn (array $fila) => $fila['user_id'] ?? 0)
                    ->map(fn (Collection $grupo, int $userId) => [
                        'id' => $userId,
                        'nombre' => $usuarios->get($userId) ?? 'Sin usuario',
                        ...$this->resumen($grupo),
                    ])
                    ->sortByDesc('monto')
                    ->values(),
            ])
            ->filter(fn (array $area) => $area['usuarios']->isNotEmpty())
            ->sortBy('nombre')
            ->values();

        // Si una factura junta apoyos de varias personas, cuenta para cada una (una vez por persona).
        $porPersonaYFactura = $apoyos->unique(fn (array $fila) => $fila['persona_id'].'-'.$fila['invoice_id'])->values();
        $porPersona = ($desde === null ? $porPersonaYFactura : $porPersonaYFactura->filter(fn (array $fila) => $fila['fecha']->greaterThanOrEqualTo($desde)))
            ->groupBy(fn (array $fila) => $fila['persona_id'])
            ->map(fn (Collection $grupo, int $personaId) => ['id' => $personaId, ...$this->resumen($grupo)])
            ->sortByDesc('monto')
            ->values();
        $personas = PersonaApoya::whereIn('id', $porPersona->pluck('id'))->get(['id', 'nombre'])->keyBy('id');
        $porPersona = $porPersona->map(fn (array $fila) => [...$fila, 'nombre' => $personas->get($fila['id'])->nombre ?? 'Sin persona']);

        // Las primeras personas tal cual y el resto sumado en "Otras N", para que la gráfica no se
        // vuelva interminable.
        if ($porPersona->count() > self::MAX_BARRAS) {
            $resto = $porPersona->slice(self::MAX_BARRAS - 1);
            $porPersona = $porPersona->take(self::MAX_BARRAS - 1)->push([
                'id' => -1,
                'facturas' => $resto->sum('facturas'),
                'monto' => round($resto->sum('monto'), 2),
                'nombre' => 'Otras '.$resto->count(),
            ]);
        }

        // Tendencia: siempre los últimos 12 meses, sin importar el periodo elegido.
        $porMes = collect(range(11, 0))->map(function (int $atras) use ($ahora, $filas) {
            $mes = $ahora->startOfMonth()->subMonths($atras);
            $grupo = $filas->filter(fn (array $fila) => $fila['fecha']->format('Y-m') === $mes->format('Y-m'));

            return ['mes' => $mes->format('Y-m'), ...$this->resumen($grupo)];
        });

        return [
            'periodo' => $periodo,
            'area' => $areaElegida,
            'areas' => $areas->map(fn (Area $area) => ['id' => $area->id, 'nombre' => $area->nombre])->values(),
            'totales' => $this->resumen($enPeriodo),
            'porArea' => $porArea,
            'porUsuario' => $porUsuario,
            'porPersona' => $porPersona,
            'porMes' => $porMes,
        ];
    }

    /**
     * @param  Collection<int, covariant array{total: float}>  $grupo
     * @return array{facturas: int, monto: float}
     */
    protected function resumen(Collection $grupo): array
    {
        return ['facturas' => $grupo->count(), 'monto' => round($grupo->sum('total'), 2)];
    }
}
