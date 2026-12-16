import { Button } from '@/components/ui/button';
import type { Modalidad } from '@/types/sorteo';
import { FileDown } from 'lucide-react';

interface DescargarExtractoProps {
    href: string;
    final: boolean;
    size?: 'sm' | 'default';
}

/** Una instancia de Estímulo Poceada finalizada y con ganadores tiene extracto en PDF. */
export function tieneExtracto(
    modalidad: Modalidad | undefined,
    estado: string,
    ganadores: number,
): boolean {
    return modalidad === 'poceada' && estado === 'finalizada' && ganadores > 0;
}

/** Descarga el extracto de ganadores; el final reúne a los de todo el sorteo. */
export default function DescargarExtracto({
    href,
    final,
    size = 'default',
}: DescargarExtractoProps) {
    return (
        <Button size={size} variant="outline" asChild>
            <a href={href} download>
                <FileDown />
                {final ? 'Extracto final' : 'Extracto'}
            </a>
        </Button>
    );
}
