import CambioDeContrasenaController from '@/actions/App/Http/Controllers/Auth/CambioDeContrasenaController';
import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import AuthLayout from '@/layouts/auth-layout';
import { logout } from '@/routes';
import { Form, Head } from '@inertiajs/react';

/**
 * Primer ingreso, o después de un restablecimiento: la contraseña la generó el sistema y la vio quien la
 * entregó, así que la persona la cambia antes de usar el panel.
 */
export default function CambiarContrasena() {
    return (
        <AuthLayout
            title="Cambiar contraseña"
            description="Tu contraseña fue generada por el sistema. Elige una propia para continuar."
        >
            <Head title="Cambiar contraseña" />

            <Form
                {...CambioDeContrasenaController.update.form()}
                resetOnError
                className="flex flex-col gap-6"
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="current_password">
                                Contraseña que te entregaron
                            </Label>
                            <Input
                                id="current_password"
                                type="password"
                                name="current_password"
                                required
                                autoFocus
                                autoComplete="current-password"
                                placeholder="Contraseña actual"
                            />
                            <InputError message={errors.current_password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Nueva contraseña</Label>
                            <Input
                                id="password"
                                type="password"
                                name="password"
                                required
                                autoComplete="new-password"
                                placeholder="Al menos 8 caracteres"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Repetir la nueva contraseña
                            </Label>
                            <Input
                                id="password_confirmation"
                                type="password"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                                placeholder="Repetir contraseña"
                            />
                            <InputError
                                message={errors.password_confirmation}
                            />
                        </div>

                        <Button
                            type="submit"
                            className="mt-2 w-full"
                            disabled={processing}
                            data-test="cambiar-contrasena-button"
                        >
                            {processing && <Spinner />}
                            Guardar contraseña
                        </Button>
                    </div>
                )}
            </Form>

            <div className="text-center text-sm text-muted-foreground">
                <TextLink href={logout()} as="button">
                    Cerrar sesión
                </TextLink>
            </div>
        </AuthLayout>
    );
}
