import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { logout } from '@/routes';
import sesion from '@/routes/sesion';

// Debe coincidir con SESSION_LIFETIME (minutos) del servidor.
const LIMITE_MS = 15 * 60 * 1000;
const AVISO_MS = 60 * 1000;
// Mientras haya actividad se renueva la sesión del servidor cada 5 minutos, para no perder un
// formulario largo que se llena sin hacer peticiones.
const RENOVAR_CADA_MS = 5 * 60 * 1000;
const CLAVE_ACTIVIDAD = 'cfdi:ultima-actividad';
const CLAVE_CIERRE = 'cfdi:sesion-cerrada';
const EVENTOS = [
    'mousemove',
    'mousedown',
    'keydown',
    'scroll',
    'touchstart',
    'wheel',
] as const;

// localStorage se comparte entre pestañas: la actividad en una mantiene viva a las demás.
function leer(clave: string): number {
    try {
        return Number(localStorage.getItem(clave)) || 0;
    } catch {
        return 0;
    }
}

/** Para el login: true si esta sesión se acaba de cerrar por inactividad (en los últimos 2 minutos). */
export function cerradaPorInactividad(): boolean {
    return Date.now() - leer(CLAVE_CIERRE) < 2 * 60 * 1000;
}

function escribir(clave: string, valor: number): void {
    try {
        localStorage.setItem(clave, String(valor));
    } catch {
        // Sin almacenamiento (modo privado estricto): cada pestaña lleva su propia cuenta.
    }
}

export function CierrePorInactividad() {
    const autenticado = Boolean(
        (usePage().props.auth as { user?: unknown } | undefined)?.user,
    );
    const [restante, setRestante] = useState<number | null>(null);
    const ultimaActividad = useRef(0);
    const ultimaRenovacion = useRef(0);
    const cerrando = useRef(false);

    useEffect(() => {
        if (!autenticado) {
            return;
        }

        cerrando.current = false;
        ultimaActividad.current = Date.now();
        ultimaRenovacion.current = ultimaActividad.current;
        escribir(CLAVE_ACTIVIDAD, ultimaActividad.current);

        const renovar = () => {
            ultimaRenovacion.current = Date.now();
            fetch(sesion.mantener().url, {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            })
                .then((respuesta) => {
                    // La sesión ya había vencido en el servidor: la recarga lleva al login.
                    if (respuesta.redirected || respuesta.status === 401) {
                        window.location.reload();
                    }
                })
                .catch(() => {
                    // Sin red: se reintenta con la siguiente actividad.
                });
        };

        const registrarActividad = () => {
            const ahora = Date.now();

            // Escribir en cada movimiento del mouse es innecesario; basta con cada 5 segundos.
            if (ahora - ultimaActividad.current > 5000) {
                ultimaActividad.current = ahora;
                escribir(CLAVE_ACTIVIDAD, ahora);
            }

            if (ahora - ultimaRenovacion.current >= RENOVAR_CADA_MS) {
                renovar();
            }
        };

        const cerrarSesion = () => {
            if (cerrando.current) {
                return;
            }

            cerrando.current = true;
            escribir(CLAVE_CIERRE, Date.now());
            router.flushAll();
            router.post(logout().url);
        };

        const revisar = () => {
            const ultima = Math.max(
                ultimaActividad.current,
                leer(CLAVE_ACTIVIDAD),
            );
            const inactivo = Date.now() - ultima;

            if (inactivo >= LIMITE_MS) {
                setRestante(null);
                cerrarSesion();
            } else if (inactivo >= LIMITE_MS - AVISO_MS) {
                setRestante(Math.ceil((LIMITE_MS - inactivo) / 1000));
            } else {
                setRestante(null);
            }
        };

        // Otra pestaña cerró la sesión: esta solo recarga para mostrar el login.
        const alCambiarOtraPestana = (evento: StorageEvent) => {
            if (evento.key === CLAVE_CIERRE && !cerrando.current) {
                cerrando.current = true;
                window.setTimeout(() => window.location.reload(), 1500);
            }
        };

        EVENTOS.forEach((evento) =>
            window.addEventListener(evento, registrarActividad, {
                passive: true,
            }),
        );
        window.addEventListener('storage', alCambiarOtraPestana);
        const intervalo = window.setInterval(revisar, 1000);

        return () => {
            EVENTOS.forEach((evento) =>
                window.removeEventListener(evento, registrarActividad),
            );
            window.removeEventListener('storage', alCambiarOtraPestana);
            window.clearInterval(intervalo);
        };
    }, [autenticado]);

    const seguir = () => {
        const ahora = Date.now();
        ultimaActividad.current = ahora;
        ultimaRenovacion.current = ahora;
        escribir(CLAVE_ACTIVIDAD, ahora);
        setRestante(null);
        fetch(sesion.mantener().url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' },
        }).catch(() => {});
    };

    if (!autenticado) {
        return null;
    }

    return (
        <Dialog
            open={restante !== null}
            onOpenChange={(abierto) => !abierto && seguir()}
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>¿Sigues ahí?</DialogTitle>
                    <DialogDescription>
                        Por seguridad, tu sesión se cerrará por inactividad en{' '}
                        <span className="font-semibold text-foreground tabular-nums">
                            {restante ?? 0} s
                        </span>
                        . Lo que no hayas guardado se perderá.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        variant="outline"
                        onClick={() => {
                            router.flushAll();
                            router.post(logout().url);
                        }}
                    >
                        Cerrar sesión
                    </Button>
                    <Button onClick={seguir}>Seguir conectado</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
