import { home } from '@/routes';
import { Link } from '@inertiajs/react';
import { type PropsWithChildren } from 'react';

interface AuthLayoutProps {
    name?: string;
    title?: string;
    description?: string;
}

/**
 * Ingreso al sistema: la tarjeta, con el nombre del sistema arriba del logo, sobre un fondo de bolillas de sorteo con los colores de la pantalla del sorteo.
 * El fondo es una imagen generada para el sistema; el navegador elige el tamaño según la pantalla.
 */
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: PropsWithChildren<AuthLayoutProps>) {
    return (
        <div className="relative isolate flex min-h-svh flex-col items-center justify-center bg-[#05214a] p-6 md:p-10">
            <picture>
                <source
                    type="image/webp"
                    srcSet="/fondo-ingreso-1920.webp 1920w, /fondo-ingreso-3840.webp 3840w"
                    sizes="100vw"
                />
                <img
                    src="/fondo-ingreso-1920.jpg"
                    alt=""
                    aria-hidden="true"
                    className="absolute inset-0 -z-10 size-full object-cover"
                />
            </picture>

            <div className="w-full max-w-sm rounded-2xl bg-card p-8 text-card-foreground sm:p-10">
                <div className="flex flex-col gap-8">
                    <div className="flex flex-col items-center gap-4">
                        <p className="text-2xl font-semibold tracking-tight">
                            Sorteador Digital
                        </p>

                        <Link
                            href={home()}
                            className="flex flex-col items-center gap-2 font-medium"
                        >
                            <img
                                src="/logo-loteria.png"
                                alt="Lotería Chaqueña, ir al inicio"
                                className="mb-1 h-24 w-auto dark:[filter:drop-shadow(0_0_1px_rgb(255_255_255/0.9))_drop-shadow(0_0_1px_rgb(255_255_255/0.6))]"
                            />
                        </Link>

                        <div className="space-y-2 text-center">
                            <h1 className="text-xl font-semibold tracking-tight text-balance">
                                {title}
                            </h1>
                            <p className="text-center text-sm text-balance text-muted-foreground">
                                {description}
                            </p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
