import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * Colores de los indicadores del dashboard. Guinda y cobre son los del Ayuntamiento (guinda para la
 * facturación y los apoyos, cobre para el portal de autofactura); verde, ámbar y rojo conservan el
 * significado de los estatus (components/estatus-badge.tsx): bien, falta algo, falló.
 */
export const TONOS_INDICADOR = {
    guinda: {
        acento: 'bg-marca-texto',
        icono: 'bg-marca/10 text-marca-texto dark:bg-marca/40',
        suave: 'bg-marca/5 dark:bg-marca/20',
        texto: 'text-marca-texto',
    },
    cobre: {
        acento: 'bg-realce',
        icono: 'bg-realce/15 text-realce-texto dark:bg-realce/20',
        suave: 'bg-realce/10 dark:bg-realce/15',
        texto: 'text-realce-texto',
    },
    verde: {
        acento: 'bg-emerald-500',
        icono: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950 dark:text-emerald-300',
        suave: 'bg-emerald-50 dark:bg-emerald-950/40',
        texto: 'text-emerald-700 dark:text-emerald-300',
    },
    ambar: {
        acento: 'bg-amber-500',
        icono: 'bg-amber-100 text-amber-700 dark:bg-amber-950 dark:text-amber-300',
        suave: 'bg-amber-50 dark:bg-amber-950/40',
        texto: 'text-amber-700 dark:text-amber-300',
    },
    rojo: {
        acento: 'bg-red-500',
        icono: 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300',
        suave: 'bg-red-50 dark:bg-red-950/40',
        texto: 'text-red-700 dark:text-red-300',
    },
} as const;

export type TonoIndicador = keyof typeof TONOS_INDICADOR;

/** Tarjeta con un número grande, su ícono de color y, si lleva href, enlace a la lista. */
export function TarjetaIndicador({
    titulo,
    valor,
    nota,
    icono: Icono,
    tono,
    href,
}: {
    titulo: string;
    valor: string;
    nota?: string;
    icono: LucideIcon;
    tono: TonoIndicador;
    href?: InertiaLinkProps['href'];
}) {
    const colores = TONOS_INDICADOR[tono];
    const contenido = (
        <>
            <span
                aria-hidden
                className={cn('absolute inset-y-0 left-0 w-1', colores.acento)}
            />
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-xs font-medium text-muted-foreground">
                        {titulo}
                    </p>
                    <p className="mt-1 text-2xl font-semibold tabular-nums">
                        {valor}
                    </p>
                    {nota && (
                        <p className={cn('mt-1 text-xs', colores.texto)}>
                            {nota}
                        </p>
                    )}
                </div>
                <span
                    className={cn(
                        'flex size-10 shrink-0 items-center justify-center rounded-lg',
                        colores.icono,
                    )}
                >
                    <Icono className="size-5" />
                </span>
            </div>
        </>
    );
    const clases =
        'relative block overflow-hidden rounded-xl border bg-card p-4 pl-5 text-card-foreground shadow-xs';

    if (href) {
        return (
            <Link
                href={href}
                className={cn(
                    clases,
                    'transition hover:-translate-y-0.5 hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                )}
            >
                {contenido}
            </Link>
        );
    }

    return <div className={clases}>{contenido}</div>;
}
