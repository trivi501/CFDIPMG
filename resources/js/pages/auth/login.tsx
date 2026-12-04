import { Form, Head } from '@inertiajs/react';
import { useState } from 'react';
import { cerradaPorInactividad } from '@/components/cierre-por-inactividad';
import InputError from '@/components/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { botonAcceso } from '@/layouts/auth/auth-simple-layout';
import { store } from '@/routes/login';
import { request } from '@/routes/password';

type Props = {
    status?: string;
    canResetPassword: boolean;
};

export default function Login({ status, canResetPassword }: Props) {
    // Se lee una sola vez al abrir la página: el aviso no debe aparecer ni desaparecer mientras se escribe.
    const [porInactividad] = useState(cerradaPorInactividad);

    return (
        <>
            <Head title="Iniciar sesión" />

            {porInactividad && (
                <p
                    role="status"
                    className="mb-6 border-l-4 border-[#c4956f] bg-[#c4956f]/10 px-4 py-3 text-sm"
                >
                    Tu sesión se cerró después de 15 minutos sin actividad.
                    Vuelve a entrar para continuar.
                </p>
            )}

            {status && (
                <p
                    role="status"
                    className="mb-6 border-l-4 border-green-600 bg-green-600/10 px-4 py-3 text-sm"
                >
                    {status}
                </p>
            )}

            <Form
                {...store.form()}
                resetOnSuccess={['password']}
                className="grid gap-6"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Correo electrónico</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="username"
                                className="h-11"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <div className="grid gap-2">
                            <div className="flex items-baseline">
                                <Label htmlFor="password">Contraseña</Label>
                                {canResetPassword && (
                                    <TextLink
                                        href={request()}
                                        className="ml-auto text-sm"
                                        tabIndex={5}
                                    >
                                        ¿La olvidaste?
                                    </TextLink>
                                )}
                            </div>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                className="h-11"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <Button
                            type="submit"
                            size="lg"
                            className={botonAcceso}
                            tabIndex={4}
                            disabled={processing}
                            data-test="login-button"
                        >
                            {processing && <Spinner />}
                            Entrar
                        </Button>
                    </>
                )}
            </Form>
        </>
    );
}

Login.layout = {
    title: 'Iniciar sesión',
    description:
        'Entra con el correo y la contraseña que te dio el administrador del sistema.',
};
