import { createInertiaApp } from '@inertiajs/react';
import { PantallaCargando } from '@/components/pantalla-cargando';
import { Toaster } from '@/components/ui/sonner';
import { TooltipProvider } from '@/components/ui/tooltip';
import { initializeTheme } from '@/hooks/use-appearance';
import { inicializarTema } from '@/hooks/use-tema';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            // La bienvenida usa el mismo diseño que las pantallas de acceso.
            case name === 'welcome':
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                return AppLayout;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <TooltipProvider delayDuration={0}>
                {app}
                <Toaster />
                <PantallaCargando />
            </TooltipProvider>
        );
    },
    // En lugar de la barra de progreso, PantallaCargando muestra el emblema.
    progress: false,
});

// This will set light / dark mode on load...
initializeTheme();
inicializarTema();
