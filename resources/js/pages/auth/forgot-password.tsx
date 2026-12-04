import { Form, Head } from '@inertiajs/react';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { botonAcceso } from '@/layouts/auth/auth-simple-layout';
import { login } from '@/routes';
import { email } from '@/routes/password';

export default function ForgotPassword({ status }: { status?: string }) {
    return (
        <>
            <Head title="Recuperar contraseña" />

            {status && (
                <p
                    role="status"
                    className="mb-6 border-l-4 border-green-600 bg-green-600/10 px-4 py-3 text-sm"
                >
                    {status}
                </p>
            )}

            <Form {...email.form()} className="grid gap-6">
                {({ processing, errors }) => (
                    <>
                        <div className="grid gap-2">
                            <Label htmlFor="email">Correo electrónico</Label>
                            <Input
                                id="email"
                                type="email"
                                name="email"
                                autoComplete="username"
                                autoFocus
                                className="h-11"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <Button
                            className={botonAcceso}
                            disabled={processing}
                            data-test="email-password-reset-link-button"
                        >
                            {processing && <Spinner />}
                            Enviar enlace
                        </Button>
                    </>
                )}
            </Form>

            <p className="mt-8 text-sm text-muted-foreground">
                ¿Ya la recordaste?{' '}
                <TextLink href={login()}>Volver a iniciar sesión</TextLink>
            </p>
        </>
    );
}

ForgotPassword.layout = {
    title: 'Recuperar contraseña',
    description:
        'Escribe tu correo y te enviaremos un enlace para crear una contraseña nueva.',
};
