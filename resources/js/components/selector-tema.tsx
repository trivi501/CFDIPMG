import { Monitor, Moon, Palette, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Appearance } from '@/hooks/use-appearance';
import { useAppearance } from '@/hooks/use-appearance';
import type { Letra, Tema } from '@/hooks/use-tema';
import { TEMAS, useTema } from '@/hooks/use-tema';

const MODOS = [
    { value: 'light', nombre: 'Claro', icono: Sun },
    { value: 'dark', nombre: 'Oscuro', icono: Moon },
    { value: 'system', nombre: 'El del sistema', icono: Monitor },
] as const;

/** Dos círculos con los colores del tema, para reconocerlo sin leer. */
export function MuestraTema({ colores }: { colores: readonly string[] }) {
    return (
        <span aria-hidden className="flex shrink-0">
            {colores.map((color, i) => (
                <span
                    key={color}
                    className="size-4 rounded-full border border-black/15 dark:border-white/25"
                    style={{
                        backgroundColor: color,
                        marginLeft: i > 0 ? -6 : 0,
                    }}
                />
            ))}
        </span>
    );
}

/** Botón de la barra superior: tema de colores, claro/oscuro y tamaño de letra. */
export function SelectorTema() {
    const { tema, letra, cambiarTema, cambiarLetra } = useTema();
    const { appearance, updateAppearance } = useAppearance();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    variant="ghost"
                    size="icon"
                    className="size-9"
                    aria-label="Cambiar tema"
                    title="Cambiar tema"
                >
                    <Palette className="size-5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-72">
                <DropdownMenuLabel>Tema</DropdownMenuLabel>
                <DropdownMenuRadioGroup
                    value={tema}
                    onValueChange={(valor) => cambiarTema(valor as Tema)}
                >
                    {TEMAS.map((opcion) => (
                        <DropdownMenuRadioItem
                            key={opcion.value}
                            value={opcion.value}
                            className="items-start py-2"
                        >
                            <MuestraTema colores={opcion.muestra} />
                            <span className="grid gap-0.5">
                                <span className="font-medium">
                                    {opcion.nombre}
                                </span>
                                <span className="text-xs text-muted-foreground">
                                    {opcion.descripcion}
                                </span>
                            </span>
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>

                <DropdownMenuSeparator />
                <DropdownMenuLabel>Modo</DropdownMenuLabel>
                <DropdownMenuRadioGroup
                    value={appearance}
                    onValueChange={(valor) =>
                        updateAppearance(valor as Appearance)
                    }
                >
                    {MODOS.map(({ value, nombre, icono: Icono }) => (
                        <DropdownMenuRadioItem key={value} value={value}>
                            <Icono className="text-muted-foreground" />
                            {nombre}
                        </DropdownMenuRadioItem>
                    ))}
                </DropdownMenuRadioGroup>

                <DropdownMenuSeparator />
                <DropdownMenuLabel>Tamaño de letra</DropdownMenuLabel>
                <DropdownMenuRadioGroup
                    value={letra}
                    onValueChange={(valor) => cambiarLetra(valor as Letra)}
                >
                    <DropdownMenuRadioItem value="normal">
                        Normal
                    </DropdownMenuRadioItem>
                    <DropdownMenuRadioItem value="grande">
                        <span className="text-base">Grande</span>
                    </DropdownMenuRadioItem>
                </DropdownMenuRadioGroup>
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
