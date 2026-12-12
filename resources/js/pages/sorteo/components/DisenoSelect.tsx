import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';

/** El selector no admite un valor vacío: «Usar el general» se representa así y se envía como `null`. */
const USAR_EL_GENERAL = 'general';

interface DisenoSelectProps {
    id: string;
    value: string | null;
    onChange: (diseno: string | null) => void;
    error?: string;
}

/** Diseño de la pantalla de un sorteo. Sin elegir, usa el general de la página «Pantalla». */
export default function DisenoSelect({
    id,
    value,
    onChange,
    error,
}: DisenoSelectProps) {
    const { disenosPantalla } = usePage<SharedData>().props;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>Diseño de la pantalla</Label>
            <Select
                value={value ?? USAR_EL_GENERAL}
                onValueChange={(elegido) =>
                    onChange(elegido === USAR_EL_GENERAL ? null : elegido)
                }
            >
                <SelectTrigger id={id} className="w-full">
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    <SelectItem value={USAR_EL_GENERAL}>
                        Usar el general
                    </SelectItem>
                    {disenosPantalla.map((diseno) => (
                        <SelectItem key={diseno.value} value={diseno.value}>
                            {diseno.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}
