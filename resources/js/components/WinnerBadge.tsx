import { Badge } from '@/components/ui/badge';
import { Trophy } from 'lucide-react';

interface WinnerBadgeProps {
    ganadorEn: number | null;
}

/** Marca a los inscriptos que ganaron. Los demás no llevan etiqueta. */
export function WinnerBadge({ ganadorEn }: WinnerBadgeProps) {
    if (!ganadorEn) {
        return null;
    }

    return (
        <Badge
            variant="secondary"
            className="bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-200"
        >
            <Trophy />
            Ganador
        </Badge>
    );
}
