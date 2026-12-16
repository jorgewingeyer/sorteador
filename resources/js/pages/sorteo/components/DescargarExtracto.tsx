import { Button } from '@/components/ui/button';
import instanciasRoutes from '@/routes/instancias';
import type { Modalidad, TipoInstancia } from '@/types/sorteo';
import { FileDown } from 'lucide-react';

interface DescargarExtractoProps {
    instanciaId: number;
    tipo: TipoInstancia | null;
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

/** Descarga el extracto de ganadores; el de la final reúne a los de todo el sorteo. */
export default function DescargarExtracto({
    instanciaId,
    tipo,
    size = 'default',
}: DescargarExtractoProps) {
    return (
        <Button size={size} variant="outline" asChild>
            <a
                href={instanciasRoutes.extracto.url({ instancia: instanciaId })}
                download
            >
                <FileDown />
                {tipo === 'final' ? 'Extracto final' : 'Extracto'}
            </a>
        </Button>
    );
}
