import { Link } from '@inertiajs/react';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

/** Botón principal de las pantallas de acceso, en el guinda del panel. */
export const botonAcceso =
    'mt-2 h-11 w-full bg-[#7a3446] text-base text-white hover:bg-[#652a3a] focus-visible:ring-[#c4956f]';

/**
 * Pantallas de acceso (login, recuperar y cambiar contraseña): un panel guinda con el emblema del
 * Ayuntamiento y, al lado, el formulario. En celular el panel se vuelve una franja arriba.
 * Usa los mismos guinda y cobre que la pantalla de carga; el resto de la app no cambia de colores.
 */
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div className="grid min-h-svh grid-rows-[auto_1fr] bg-background lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] lg:grid-rows-none">
            <aside className="relative isolate flex flex-col overflow-hidden bg-[#7a3446] px-6 py-6 text-[#f7ece6] sm:px-10 lg:py-10">
                {/* El emblema grande, en cobre, se sale por la esquina: es la marca del panel. */}
                <img
                    src="/img/emblema-grande.png"
                    alt=""
                    aria-hidden
                    className="pointer-events-none absolute -right-28 -bottom-28 -z-10 hidden h-[115%] w-auto opacity-20 lg:block"
                />

                <Link
                    href={home()}
                    className="flex items-center gap-3 self-start rounded-md outline-none focus-visible:ring-2 focus-visible:ring-[#c4956f] focus-visible:ring-offset-4 focus-visible:ring-offset-[#7a3446]"
                >
                    <img
                        src="/img/emblema-grande.png"
                        alt=""
                        className="h-11 w-auto lg:h-14"
                    />
                    <span className="leading-tight">
                        <span className="block text-sm text-[#f7ece6]/75">
                            Ayuntamiento de
                        </span>
                        <span className="block text-lg font-semibold">
                            Guadalupe
                        </span>
                    </span>
                </Link>

                <div className="mt-6 max-w-md lg:mt-auto lg:mb-auto">
                    <p className="text-2xl leading-tight font-semibold tracking-tight text-balance sm:text-3xl lg:text-5xl">
                        Facturación electrónica
                    </p>
                    <p className="mt-3 hidden max-w-sm text-base text-[#f7ece6]/80 lg:block">
                        Recibos de pago, facturas CFDI, compras y apoyos del
                        Ayuntamiento, en un solo sistema.
                    </p>
                </div>

                <p className="hidden text-sm text-[#f7ece6]/65 lg:block">
                    Administración 2024–2027
                </p>
            </aside>

            <main className="flex items-start justify-center px-6 py-10 sm:px-10 lg:items-center">
                <div className="w-full max-w-sm">
                    {(title || description) && (
                        <div className="mb-8">
                            {title && (
                                <h1 className="text-2xl font-semibold tracking-tight">
                                    {title}
                                </h1>
                            )}
                            {description && (
                                <p className="mt-2 text-muted-foreground">
                                    {description}
                                </p>
                            )}
                        </div>
                    )}
                    {children}
                </div>
            </main>
        </div>
    );
}
