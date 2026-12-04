import { Head, Link, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    AlertTriangle,
    ArrowRight,
    Clock,
    FileCheck2,
    Globe,
    HandHeart,
    Landmark,
} from 'lucide-react';
import type { Graficas } from '@/components/dashboard-graficas';
import { DashboardGraficas } from '@/components/dashboard-graficas';
import { EstatusBadge } from '@/components/estatus-badge';
import {
    TarjetaIndicador,
    TONOS_INDICADOR,
} from '@/components/tarjeta-indicador';
import type { TonoIndicador } from '@/components/tarjeta-indicador';
import { usePermissions } from '@/hooks/use-permissions';
import { fechaMxDeMomento } from '@/lib/fechas';
import { nombreReceptor } from '@/lib/receptor';
import { cn } from '@/lib/utils';
import { dashboard } from '@/routes';
import apoyosRutas from '@/routes/apoyos';
import invoices from '@/routes/invoices';
import receipts from '@/routes/receipts';

type Invoice = {
    id: number;
    uuid?: string | null;
    series?: string | null;
    folio: string | null;
    status: string;
    total: string;
    issued_at: string | null;
    receptor_nombre: string | null;
    customer: { legal_name: string } | null;
};

type PageProps = {
    stats: {
        pendingReceipts: number;
        invoicedThisMonth: number;
        failedReceipts: number;
        totalAmountThisMonth: string;
    };
    recentInvoices: Invoice[];
    apoyos: { emitidas: number; esteMes: number; monto: number } | null;
    autofactura: {
        hoy: number;
        esteMes: number;
        montoMes: number;
        total: number;
        recientes: Invoice[];
    } | null;
    graficas: Graficas | null;
};

const moneda = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

const numero = (n: number) => n.toLocaleString('es-MX');

const nombreDelMes = new Intl.DateTimeFormat('es-MX', {
    month: 'long',
    year: 'numeric',
}).format(new Date());

function EncabezadoSeccion({
    icono: Icono,
    tono,
    titulo,
    descripcion,
}: {
    icono: LucideIcon;
    tono: TonoIndicador;
    titulo: string;
    descripcion?: string;
}) {
    return (
        <div className="flex items-center gap-3">
            <span
                className={cn(
                    'flex size-9 items-center justify-center rounded-lg',
                    TONOS_INDICADOR[tono].icono,
                )}
            >
                <Icono className="size-5" />
            </span>
            <div>
                <h2 className="text-lg font-semibold tracking-tight">
                    {titulo}
                </h2>
                {descripcion && (
                    <p className="text-sm text-muted-foreground">
                        {descripcion}
                    </p>
                )}
            </div>
        </div>
    );
}

/** Lista corta de facturas: receptor, folio y fecha, total y estatus. */
function ListaFacturas({
    facturas,
    vacio,
}: {
    facturas: Invoice[];
    vacio: string;
}) {
    if (facturas.length === 0) {
        return (
            <p className="rounded-lg border border-dashed p-6 text-center text-sm text-muted-foreground">
                {vacio}
            </p>
        );
    }

    return (
        <ul className="divide-y">
            {facturas.map((factura) => (
                <li
                    key={factura.id}
                    className="flex items-center justify-between gap-3 py-3 text-sm"
                >
                    <div className="min-w-0">
                        <Link
                            href={invoices.show(factura)}
                            className="block truncate font-medium hover:underline"
                        >
                            {nombreReceptor(factura) ?? 'Cliente'}
                        </Link>
                        <p className="text-xs text-muted-foreground">
                            Folio {factura.series ?? ''}
                            {factura.folio ?? '—'}
                            {factura.issued_at &&
                                ` · ${fechaMxDeMomento(factura.issued_at)}`}
                        </p>
                    </div>
                    <div className="shrink-0 text-right">
                        <p className="font-medium tabular-nums">
                            {moneda.format(Number(factura.total))}
                        </p>
                        <EstatusBadge
                            tipo="factura"
                            estatus={factura.status}
                            className="mt-1"
                        />
                    </div>
                </li>
            ))}
        </ul>
    );
}

function Panel({
    icono,
    tono,
    titulo,
    descripcion,
    pie,
    className,
    children,
}: {
    icono: LucideIcon;
    tono: TonoIndicador;
    titulo: string;
    descripcion?: string;
    pie?: React.ReactNode;
    className?: string;
    children: React.ReactNode;
}) {
    return (
        <section
            className={cn(
                'relative flex flex-col overflow-hidden rounded-xl border bg-card text-card-foreground shadow-xs',
                className,
            )}
        >
            <span
                aria-hidden
                className={cn(
                    'absolute inset-x-0 top-0 h-1',
                    TONOS_INDICADOR[tono].acento,
                )}
            />
            <div className="p-4 pt-5">
                <EncabezadoSeccion
                    icono={icono}
                    tono={tono}
                    titulo={titulo}
                    descripcion={descripcion}
                />
            </div>
            <div className="@container flex-1 px-4 pb-4">{children}</div>
            {pie && <div className="border-t px-4 py-3">{pie}</div>}
        </section>
    );
}

function PanelAutofactura({
    datos,
}: {
    datos: NonNullable<PageProps['autofactura']>;
}) {
    const colores = TONOS_INDICADOR.cobre;
    const cifras = [
        { titulo: 'Hoy', valor: numero(datos.hoy) },
        { titulo: 'Este mes', valor: numero(datos.esteMes) },
        { titulo: 'Monto del mes', valor: moneda.format(datos.montoMes) },
        { titulo: 'Total emitidas', valor: numero(datos.total) },
    ];

    return (
        <Panel
            icono={Globe}
            tono="cobre"
            titulo="Portal de autofactura"
            descripcion="Facturas que los contribuyentes timbran solos desde el portal."
            pie={
                <Link
                    href={invoices.index({
                        query: { origen: 'autofactura' },
                    })}
                    className={cn(
                        'inline-flex items-center gap-1 text-sm font-medium hover:underline',
                        colores.texto,
                    )}
                >
                    Ver todas las facturas del portal
                    <ArrowRight className="size-4" />
                </Link>
            }
        >
            <div className="mb-3 grid grid-cols-2 gap-2 @xl:grid-cols-4">
                {cifras.map((cifra) => (
                    <div
                        key={cifra.titulo}
                        className={cn('rounded-lg p-3', colores.suave)}
                    >
                        <p className="text-xs text-muted-foreground">
                            {cifra.titulo}
                        </p>
                        <p
                            className={cn(
                                'mt-0.5 text-lg font-semibold break-words tabular-nums',
                                colores.texto,
                            )}
                        >
                            {cifra.valor}
                        </p>
                    </div>
                ))}
            </div>
            <ListaFacturas
                facturas={datos.recientes}
                vacio="Todavía no se ha emitido ninguna factura desde el portal."
            />
        </Panel>
    );
}

/** Saludo según la hora del navegador. */
function saludo(): string {
    const hora = new Date().getHours();

    if (hora < 12) {
        return 'Buenos días';
    }

    return hora < 19 ? 'Buenas tardes' : 'Buenas noches';
}

const fechaDeHoy = new Intl.DateTimeFormat('es-MX', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
}).format(new Date());

/** Franja guinda de arriba, con el emblema del Ayuntamiento como en el login. */
function Bienvenida() {
    const nombre = usePage().props.auth.user?.name?.split(' ')[0];

    return (
        <section className="relative isolate overflow-hidden rounded-xl bg-marca px-6 py-6 text-sobre-marca shadow-sm sm:px-8 sm:py-7">
            <img
                src="/img/emblema-grande.png"
                alt=""
                aria-hidden
                className="pointer-events-none absolute -top-10 right-4 -z-10 h-[170%] w-auto opacity-15 sm:right-10"
            />
            <span
                aria-hidden
                className="absolute inset-x-0 bottom-0 h-1 bg-realce"
            />
            <p className="text-sm text-sobre-marca/75 first-letter:uppercase">
                {fechaDeHoy}
            </p>
            <h1 className="mt-1 text-2xl font-semibold tracking-tight sm:text-3xl">
                {saludo()}
                {nombre ? `, ${nombre}` : ''}
            </h1>
            <p className="mt-1 max-w-xl text-sobre-marca/85">
                Así va la facturación de {nombreDelMes} en el Ayuntamiento de
                Guadalupe.
            </p>
        </section>
    );
}

export default function Dashboard({
    stats,
    recentInvoices,
    apoyos,
    autofactura,
    graficas,
}: PageProps) {
    const { can } = usePermissions();
    const puedeVerFacturas = can('invoices.view');
    const puedeVerRecibos = can('receipts.view');

    return (
        <>
            <Head title="Dashboard" />
            <div className="flex h-full flex-1 flex-col gap-6 overflow-x-auto rounded-xl p-4">
                <Bienvenida />

                <section className="space-y-3">
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        <TarjetaIndicador
                            titulo="Facturadas este mes"
                            valor={numero(stats.invoicedThisMonth)}
                            nota="Facturas vigentes"
                            icono={FileCheck2}
                            tono="guinda"
                            href={
                                puedeVerFacturas
                                    ? invoices.index({
                                          query: { status: 'valid' },
                                      })
                                    : undefined
                            }
                        />
                        <TarjetaIndicador
                            titulo="Monto facturado este mes"
                            valor={moneda.format(
                                Number(stats.totalAmountThisMonth),
                            )}
                            nota="Suma de las facturas vigentes"
                            icono={Landmark}
                            tono="verde"
                        />
                        {apoyos && (
                            <TarjetaIndicador
                                titulo="Facturas de apoyos emitidas"
                                valor={numero(apoyos.emitidas)}
                                nota={`${numero(apoyos.esteMes)} este mes · ${moneda.format(apoyos.monto)} en total`}
                                icono={HandHeart}
                                tono="guinda"
                                href={apoyosRutas.index({
                                    query: { estatus: 'facturado' },
                                })}
                            />
                        )}
                        {autofactura && (
                            <TarjetaIndicador
                                titulo="Autofacturas este mes"
                                valor={numero(autofactura.esteMes)}
                                nota={`${numero(autofactura.hoy)} hoy · ${numero(autofactura.total)} en total`}
                                icono={Globe}
                                tono="cobre"
                                href={invoices.index({
                                    query: { origen: 'autofactura' },
                                })}
                            />
                        )}
                        <TarjetaIndicador
                            titulo="Recibos pendientes"
                            valor={numero(stats.pendingReceipts)}
                            nota="Por facturar"
                            icono={Clock}
                            tono="ambar"
                            href={
                                puedeVerRecibos
                                    ? receipts.index({
                                          query: { status: 'pending' },
                                      })
                                    : undefined
                            }
                        />
                        <TarjetaIndicador
                            titulo="Recibos fallidos"
                            valor={numero(stats.failedReceipts)}
                            nota="El SAT o Facturapi los rechazó"
                            icono={AlertTriangle}
                            tono="rojo"
                            href={
                                puedeVerRecibos
                                    ? receipts.index({
                                          query: { status: 'failed' },
                                      })
                                    : undefined
                            }
                        />
                    </div>
                </section>

                <div className="grid gap-4 lg:grid-cols-2">
                    {autofactura && <PanelAutofactura datos={autofactura} />}
                    <Panel
                        icono={FileCheck2}
                        tono="guinda"
                        titulo="Facturas recientes"
                        descripcion="Las últimas generadas en el sistema."
                        className={autofactura ? undefined : 'lg:col-span-2'}
                        pie={
                            puedeVerFacturas ? (
                                <Link
                                    href={invoices.index()}
                                    className={cn(
                                        'inline-flex items-center gap-1 text-sm font-medium hover:underline',
                                        TONOS_INDICADOR.guinda.texto,
                                    )}
                                >
                                    Ver todas las facturas
                                    <ArrowRight className="size-4" />
                                </Link>
                            ) : undefined
                        }
                    >
                        <ListaFacturas
                            facturas={recentInvoices}
                            vacio="Aún no se han generado facturas."
                        />
                    </Panel>
                </div>

                {graficas && <DashboardGraficas graficas={graficas} />}
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: dashboard(),
        },
    ],
};
