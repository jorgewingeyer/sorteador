import { format, parseISO } from 'date-fns';
import { es } from 'date-fns/locale';

/** Fecha y hora local `yyyy-MM-ddTHH:mm` como "jue 03/12, 21:00". */
export function formatFechaHora(value: string): string {
    return format(parseISO(value), 'EEE dd/MM, HH:mm', { locale: es });
}
