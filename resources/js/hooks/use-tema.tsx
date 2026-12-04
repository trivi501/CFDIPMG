import { useSyncExternalStore } from 'react';

/**
 * Tema de colores y tamaño de letra de cada usuario, aparte del claro/oscuro de use-appearance.
 * Se guardan en este navegador y se aplican como data-tema / data-letra en <html>; los colores de
 * cada tema están en resources/css/app.css. El script de app.blade.php los aplica antes de pintar
 * para que no parpadee el tema del Ayuntamiento al cargar.
 */
export const TEMAS = [
    {
        value: 'ayuntamiento',
        nombre: 'Ayuntamiento',
        descripcion: 'Guinda y cobre, los colores oficiales.',
        muestra: ['#7a3446', '#c4956f'],
    },
    {
        value: 'clasico',
        nombre: 'Clásico',
        descripcion: 'Gris y blanco, sin color de marca.',
        muestra: ['#262626', '#d4d4d4'],
    },
    {
        value: 'contraste',
        nombre: 'Alto contraste',
        descripcion: 'Para baja visión: textos y bordes más marcados.',
        muestra: ['#000000', '#ffd400'],
    },
    {
        value: 'daltonismo',
        nombre: 'Daltonismo',
        descripcion:
            'Estatus en azul, amarillo y naranja en vez de verde y rojo.',
        muestra: ['#2563eb', '#f97316'],
    },
] as const;

export type Tema = (typeof TEMAS)[number]['value'];
export type Letra = 'normal' | 'grande';

const CLAVE_TEMA = 'cfdi:tema';
const CLAVE_LETRA = 'cfdi:letra';

const listeners = new Set<() => void>();

function leer(clave: string): string | null {
    try {
        return localStorage.getItem(clave);
    } catch {
        return null;
    }
}

function guardar(clave: string, valor: string): void {
    try {
        localStorage.setItem(clave, valor);
    } catch {
        // Sin almacenamiento: el cambio dura hasta recargar.
    }
}

function temaGuardado(): Tema {
    const valor = leer(CLAVE_TEMA);

    return TEMAS.some((tema) => tema.value === valor)
        ? (valor as Tema)
        : 'ayuntamiento';
}

function letraGuardada(): Letra {
    return leer(CLAVE_LETRA) === 'grande' ? 'grande' : 'normal';
}

let temaActual: Tema = 'ayuntamiento';
let letraActual: Letra = 'normal';

function aplicar(): void {
    if (typeof document === 'undefined') {
        return;
    }

    document.documentElement.dataset.tema = temaActual;
    document.documentElement.dataset.letra = letraActual;
}

export function inicializarTema(): void {
    if (typeof window === 'undefined') {
        return;
    }

    temaActual = temaGuardado();
    letraActual = letraGuardada();
    aplicar();
}

const subscribe = (callback: () => void) => {
    listeners.add(callback);

    return () => listeners.delete(callback);
};

const notificar = () => listeners.forEach((listener) => listener());

export function useTema() {
    const tema = useSyncExternalStore(
        subscribe,
        () => temaActual,
        () => 'ayuntamiento' as Tema,
    );
    const letra = useSyncExternalStore(
        subscribe,
        () => letraActual,
        () => 'normal' as Letra,
    );

    const cambiarTema = (nuevo: Tema) => {
        temaActual = nuevo;
        guardar(CLAVE_TEMA, nuevo);
        aplicar();
        notificar();
    };

    const cambiarLetra = (nueva: Letra) => {
        letraActual = nueva;
        guardar(CLAVE_LETRA, nueva);
        aplicar();
        notificar();
    };

    return { tema, letra, cambiarTema, cambiarLetra } as const;
}
