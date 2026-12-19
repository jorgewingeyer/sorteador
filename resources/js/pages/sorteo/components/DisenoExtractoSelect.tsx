import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { DisenoExtracto } from '@/types/sorteo';

const DISENOS: { value: DisenoExtracto; label: string }[] = [
    { value: 'clasico', label: 'Clásico' },
    { value: 'navidad', label: 'Navidad' },
];

interface DisenoExtractoSelectProps {
    id: string;
    value: DisenoExtracto;
    onChange: (diseno: DisenoExtracto) => void;
    error?: string;
}

/** Diseño del PDF con los ganadores de Estímulo Poceada. */
export default function DisenoExtractoSelect({
    id,
    value,
    onChange,
    error,
}: DisenoExtractoSelectProps) {
    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>Diseño del extracto</Label>
            <Select
                value={value}
                onValueChange={(elegido) => onChange(elegido as DisenoExtracto)}
            >
                <SelectTrigger
                    id={id}
                    className="w-full"
                    aria-invalid={Boolean(error)}
                    aria-describedby={`${id}-nota`}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {DISENOS.map((diseno) => (
                        <SelectItem key={diseno.value} value={diseno.value}>
                            {diseno.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <p id={`${id}-nota`} className="text-sm text-muted-foreground">
                El de Navidad agrega el número de sorteo y la fecha y hora de
                venta de cada ticket.
            </p>
            <InputError message={error} />
        </div>
    );
}
