import InputError from '@/components/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { Modalidad } from '@/types/sorteo';

const MODALIDADES: { value: Modalidad; label: string }[] = [
    { value: 'padron', label: 'Padrón CSV' },
    { value: 'poceada', label: 'Estímulo Poceada' },
];

interface ModalidadSelectProps {
    id: string;
    value: Modalidad;
    onChange: (modalidad: Modalidad) => void;
    /** Motivo por el que no se puede cambiar; si se indica, el selector queda deshabilitado. */
    bloqueo?: string | null;
    ayuda?: string | null;
    error?: string;
}

/** Cómo se cargan los participantes: un padrón CSV o los archivos de tickets de la Poceada. */
export default function ModalidadSelect({
    id,
    value,
    onChange,
    bloqueo,
    ayuda,
    error,
}: ModalidadSelectProps) {
    const nota = bloqueo ?? ayuda;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>Modalidad</Label>
            <Select
                value={value}
                onValueChange={(elegida) => onChange(elegida as Modalidad)}
                disabled={Boolean(bloqueo)}
            >
                <SelectTrigger
                    id={id}
                    className="w-full"
                    aria-invalid={Boolean(error)}
                    aria-describedby={nota ? `${id}-nota` : undefined}
                >
                    <SelectValue />
                </SelectTrigger>
                <SelectContent>
                    {MODALIDADES.map((modalidad) => (
                        <SelectItem
                            key={modalidad.value}
                            value={modalidad.value}
                        >
                            {modalidad.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            {nota && (
                <p id={`${id}-nota`} className="text-sm text-muted-foreground">
                    {nota}
                </p>
            )}
            <InputError message={error} />
        </div>
    );
}
