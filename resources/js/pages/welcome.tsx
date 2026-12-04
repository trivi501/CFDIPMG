import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, LogIn } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { botonAcceso } from '@/layouts/auth/auth-simple-layout';
import { dashboard, login } from '@/routes';

/** Portada: el mismo panel guinda que el login, con el botón para entrar (o volver al panel). */
export default function Welcome() {
    const { auth } = usePage<{ auth: { user: { name: string } | null } }>()
        .props;

    return (
        <>
            <Head title="Bienvenido" />

            {auth.user ? (
                <div className="grid gap-4">
                    <p className="text-muted-foreground">
                        Ya iniciaste sesión como{' '}
                        <span className="font-medium text-foreground">
                            {auth.user.name}
                        </span>
                        .
                    </p>
                    <Button asChild size="lg" className={botonAcceso}>
                        <Link href={dashboard()}>
                            Ir al dashboard <ArrowRight />
                        </Link>
                    </Button>
                </div>
            ) : (
                <div className="grid gap-4">
                    <Button asChild size="lg" className={botonAcceso}>
                        <Link href={login()}>
                            <LogIn /> Iniciar sesión
                        </Link>
                    </Button>
                    <p className="text-sm text-muted-foreground">
                        ¿No tienes acceso? Pídeselo al administrador del
                        sistema.
                    </p>
                </div>
            )}
        </>
    );
}

Welcome.layout = {
    title: 'Bienvenido',
    description:
        'Sistema de facturación electrónica del Ayuntamiento de Guadalupe.',
};
