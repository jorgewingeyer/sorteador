import { ToggleTheme } from '@/layouts/app/toogle-theme';
import { login, sorteo } from '@/routes';
import { Link } from '@inertiajs/react';
import type React from 'react';

interface HeaderProps {
    isAuthenticated: boolean;
}

/**
 * Header con navegación
 * Responsabilidad única: mostrar navegación superior
 */
export function Header({ isAuthenticated }: HeaderProps) {
    return (
        <header className="absolute top-0 right-0 left-0 z-30 bg-gradient-to-b from-black/50 to-transparent">
            <nav className="mx-auto flex max-w-7xl items-center justify-end gap-3 px-8 py-5">
                {isAuthenticated ? (
                    <>
                        <Link
                            href={sorteo()}
                            className="rounded-full px-5 py-2 text-sm font-semibold backdrop-blur-sm transition-all duration-200"
                            style={{
                                color: 'white',
                                border: '1px solid rgba(255,255,255,0.4)',
                            }}
                        >
                            Panel
                        </Link>
                        <div
                            style={{
                                width: '1px',
                                height: '20px',
                                background: 'rgba(255,255,255,0.3)',
                            }}
                        />
                        <ThemeToggle />
                    </>
                ) : (
                    <>
                        <Link
                            href={login()}
                            className="px-4 py-2 text-sm font-medium transition-colors duration-200"
                            style={{ color: 'rgba(255,255,255,0.9)' }}
                        >
                            Iniciar Sesión
                        </Link>
                        <div
                            style={{
                                width: '1px',
                                height: '20px',
                                background: 'rgba(255,255,255,0.3)',
                            }}
                        />
                        <ThemeToggle />
                    </>
                )}
            </nav>
        </header>
    );
}

function ThemeToggle() {
    return (
        <div
            style={
                {
                    '--foreground': '255 255 255',
                    color: 'white',
                } as React.CSSProperties
            }
        >
            <ToggleTheme />
        </div>
    );
}
