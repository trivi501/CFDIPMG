import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * Colores de los indicadores del dashboard. Siguen el mismo significado que los estatus
 * (components/estatus-badge.tsx): verde = bien, ámbar = falta algo, rojo = falló, azul = facturación;
 * violeta para los apoyos y turquesa para el portal de autofactura.
 */
export const TONOS_INDICADOR = {
    azul: {
        acento: 'bg-blue-500',
        icono: 'bg-blue-100 text-blue-700 dark:bg-blue-950 dark:text-blue-300',
        suave: 'bg-blue-50 dark:bg-blue-950/40',
        texto: 'text-blue-700 dark:text-blue-300',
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
    violeta: {
        acento: 'bg-violet-500',
        icono: 'bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300',
        suave: 'bg-violet-50 dark:bg-violet-950/40',
        texto: 'text-violet-700 dark:text-violet-300',
    },
    turquesa: {
        acento: 'bg-teal-500',
        icono: 'bg-teal-100 text-teal-700 dark:bg-teal-950 dark:text-teal-300',
        suave: 'bg-teal-50 dark:bg-teal-950/40',
        texto: 'text-teal-700 dark:text-teal-300',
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
                    'transition-shadow hover:shadow-md focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                )}
            >
                {contenido}
            </Link>
        );
    }

    return <div className={clases}>{contenido}</div>;
}
