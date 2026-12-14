import { Button } from '@/components/ui/button';
import { Calendar } from '@/components/ui/calendar';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { addDays, format, parseISO } from 'date-fns';
import { es } from 'date-fns/locale';
import { useState } from 'react';

interface DateTimePickerProps {
    /** Fecha y hora local, `yyyy-MM-ddTHH:mm`, o vacío si todavía no se eligió. */
    value: string;
    onChange: (value: string) => void;
    /** Hora que se propone al elegir un día. */
    defaultTime?: string;
}

const formatDay = (day: Date) =>
    format(day, "EEEE d 'de' MMMM 'de' yyyy", { locale: es });
const pad = (number: number) => String(number).padStart(2, '0');
const HOURS = Array.from({ length: 24 }, (_, hour) => pad(hour));
const MINUTES = Array.from({ length: 12 }, (_, step) => pad(step * 5));

/**
 * Calendario a la vista con la hora al lado. La fecha elegida se muestra en palabras
 * para detectar de un vistazo un día o un mes equivocado.
 */
export function DateTimePicker({
    value,
    onChange,
    defaultTime = '20:00',
}: DateTimePickerProps) {
    const [datePart = '', timePart = ''] = value.split('T');
    const selected = datePart ? parseISO(datePart) : undefined;

    // La hora se puede elegir antes que el día
    const [time, setTime] = useState(timePart || defaultTime);
    const [month, setMonth] = useState(() => selected ?? new Date());
    const [hour, minute] = time.split(':');

    // Una hora ya guardada puede no ser múltiplo de 5
    const minutes = MINUTES.includes(minute)
        ? MINUTES
        : [...MINUTES, minute].sort();

    const chooseDay = (day: Date) => {
        setMonth(day);
        onChange(`${format(day, 'yyyy-MM-dd')}T${time}`);
    };

    const chooseTime = (next: string) => {
        setTime(next);
        if (datePart) onChange(`${datePart}T${next}`);
    };

    return (
        <div className="space-y-3">
            <div className="flex flex-col gap-4 sm:flex-row">
                <Calendar
                    mode="single"
                    required
                    locale={es}
                    selected={selected}
                    onSelect={chooseDay}
                    month={month}
                    onMonthChange={setMonth}
                    labels={{
                        labelPrevious: () => 'Mes anterior',
                        labelNext: () => 'Mes siguiente',
                        labelDayButton: (
                            day,
                            { today, selected: isSelected },
                        ) =>
                            [
                                formatDay(day),
                                today && 'hoy',
                                isSelected && 'elegido',
                            ]
                                .filter(Boolean)
                                .join(', '),
                    }}
                    className="mx-auto rounded-md border [--cell-size:--spacing(9)] sm:mx-0"
                />

                <div className="flex flex-1 flex-col gap-4">
                    <div className="space-y-2">
                        <Label>Día</Label>
                        <div className="flex gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() => chooseDay(new Date())}
                            >
                                Hoy
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    chooseDay(addDays(new Date(), 1))
                                }
                            >
                                Mañana
                            </Button>
                        </div>
                    </div>

                    <div className="space-y-2">
                        <Label>Hora</Label>
                        <div className="flex items-center gap-2">
                            <Select
                                value={hour}
                                onValueChange={(next) =>
                                    chooseTime(`${next}:${minute}`)
                                }
                            >
                                <SelectTrigger
                                    className="w-20"
                                    aria-label="Hora"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="max-h-64">
                                    {HOURS.map((option) => (
                                        <SelectItem key={option} value={option}>
                                            {option}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <span className="text-muted-foreground">:</span>
                            <Select
                                value={minute}
                                onValueChange={(next) =>
                                    chooseTime(`${hour}:${next}`)
                                }
                            >
                                <SelectTrigger
                                    className="w-20"
                                    aria-label="Minutos"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent className="max-h-64">
                                    {minutes.map((option) => (
                                        <SelectItem key={option} value={option}>
                                            {option}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <span className="text-sm text-muted-foreground">
                                hs
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <p
                className="rounded-md bg-muted px-3 py-2 text-sm"
                aria-live="polite"
            >
                {selected ? (
                    <span className="inline-block font-medium first-letter:uppercase">
                        {formatDay(selected)}, {time} hs
                    </span>
                ) : (
                    <span className="text-muted-foreground">
                        Elige un día en el calendario.
                    </span>
                )}
            </p>
        </div>
    );
}
