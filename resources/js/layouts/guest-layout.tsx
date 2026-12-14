import type { ReactNode } from 'react';

interface GuestLayoutProps {
    children: ReactNode;
}

function DecorativeOrbs() {
    return (
        <div className="pointer-events-none absolute inset-0 overflow-hidden">
            <div className="spin-slow absolute top-20 left-10 h-96 w-96 rounded-full bg-yellow-400 opacity-20 mix-blend-overlay blur-3xl filter" />
            <div
                className="spin-slow absolute right-10 bottom-20 h-96 w-96 rounded-full bg-orange-400 opacity-20 mix-blend-overlay blur-3xl filter"
                style={{ animationDelay: '3s' }}
            />
            <div
                className="spin-slow absolute top-1/2 left-1/2 h-96 w-96 rounded-full bg-red-400 opacity-10 mix-blend-overlay blur-3xl filter"
                style={{ animationDelay: '6s' }}
            />
        </div>
    );
}

export default function GuestLayout({ children }: GuestLayoutProps) {
    return (
        <div
            className="lottery-pattern relative flex min-h-screen flex-col overflow-hidden"
            style={{
                fontFamily: 'Montserrat, sans-serif',
                // Color base explícito: rompe la herencia de `body { color: foreground }`
                // y establece blanco como color local para todos los hijos.
                color: 'white',
                // Gradiente inline: GuestLayout es autosuficiente, no depende de welcome.css
                background:
                    'linear-gradient(135deg, #063565 0%, #084B8A 25%, #042242 50%, #084B8A 75%, #063565 100%)',
                backgroundSize: '200% 200%',
                animation: 'gradient-shift 15s ease infinite',
            }}
        >
            <DecorativeOrbs />
            {children}
        </div>
    );
}
