import { DateTimePicker } from '@/components/DateTimePicker';
import { Button } from '@/components/ui/button';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { formatFechaHora } from '@/lib/fechas';
import { cn } from '@/lib/utils';
import { CalendarIcon } from 'lucide-react';
import { useState } from 'react';

interface FechaPopoverProps {
    value: string;
    onChange: (value: string) => void;
    label: string;
    invalid?: boolean;
}

export default function FechaPopover({
    value,
    onChange,
    label,
    invalid = false,
}: FechaPopoverProps) {
    const [open, setOpen] = useState(false);

    return (
        <Popover open={open} onOpenChange={setOpen}>
            <PopoverTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    aria-label={
                        value ? `${label}: ${formatFechaHora(value)}` : label
                    }
                    aria-invalid={invalid}
                    className={cn(
                        'w-full justify-start font-normal',
                        !value && 'text-muted-foreground',
                    )}
                >
                    <CalendarIcon />
                    {value ? formatFechaHora(value) : 'Elegir fecha y hora'}
                </Button>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                className="max-h-[80vh] w-auto max-w-[95vw] space-y-3 overflow-y-auto sm:min-w-md"
            >
                <DateTimePicker value={value} onChange={onChange} />
                <div className="flex justify-end">
                    <Button
                        type="button"
                        size="sm"
                        onClick={() => setOpen(false)}
                    >
                        Listo
                    </Button>
                </div>
            </PopoverContent>
        </Popover>
    );
}
