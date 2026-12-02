import { DateTimePicker } from "@/components/DateTimePicker"
import { Button } from "@/components/ui/button"
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog"
import { Input } from "@/components/ui/input"
import { Label } from "@/components/ui/label"
import instancias from "@/routes/instancias"
import sorteo from "@/routes/sorteo"
import type { InstanciaSorteoItem } from "@/types/sorteo"
import { useForm } from "@inertiajs/react"

interface InstanciaFormDialogProps {
  open: boolean
  onOpenChange: (open: boolean) => void
  sorteoId: number
  /** Si se indica, se edita esa instancia; si no, se crea una nueva. */
  instancia?: InstanciaSorteoItem
  onSaved?: () => void
}

/**
 * El formulario toma sus valores al montarse: quien lo usa debe darle un `key` que cambie
 * con los datos de la instancia.
 */
export default function InstanciaFormDialog({ open, onOpenChange, sorteoId, instancia, onSaved }: InstanciaFormDialogProps) {
  const { data, setData, post, patch, processing, errors, reset, clearErrors } = useForm<{
    nombre: string
    fecha_ejecucion: string
    error?: string
  }>({
    nombre: instancia?.nombre ?? "",
    fecha_ejecucion: instancia?.fecha_ejecucion_input ?? "",
  })

  const handleOpenChange = (next: boolean) => {
    if (!next) {
      reset()
      clearErrors()
    }
    onOpenChange(next)
  }

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault()

    const options = {
      preserveScroll: true,
      onSuccess: () => {
        handleOpenChange(false)
        onSaved?.()
      },
    }

    if (instancia) {
      patch(instancias.update.url({ instancia: instancia.id }), options)
    } else {
      post(sorteo.instancias.store.url(sorteoId), options)
    }
  }

  return (
    <Dialog open={open} onOpenChange={handleOpenChange}>
      <DialogContent className="max-h-[95vh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>{instancia ? "Editar Instancia" : "Crear Nueva Instancia"}</DialogTitle>
          <DialogDescription>
            {instancia
              ? "Corrige el nombre o la fecha. Los participantes, premios y ganadores no cambian."
              : "Indica el nombre y cuándo se sortea."}
          </DialogDescription>
        </DialogHeader>
        <form onSubmit={handleSubmit} className="space-y-4">
          {errors.error && (
            <div className="p-3 text-sm text-red-500 bg-red-50 rounded-md border border-red-200 dark:bg-red-950/40 dark:border-red-900/60">
              {errors.error}
            </div>
          )}
          <div className="grid gap-2">
            <Label htmlFor="nombre">Nombre</Label>
            <Input
              id="nombre"
              value={data.nombre}
              onChange={(e) => setData("nombre", e.target.value)}
              placeholder="Ej: Sorteo de Reyes"
            />
            {errors.nombre && <p className="text-sm text-red-500">{errors.nombre}</p>}
          </div>
          <div className="grid gap-2">
            <Label>Fecha de Ejecución</Label>
            <DateTimePicker value={data.fecha_ejecucion} onChange={(value) => setData("fecha_ejecucion", value)} />
            {errors.fecha_ejecucion && <p className="text-sm text-red-500">{errors.fecha_ejecucion}</p>}
          </div>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => handleOpenChange(false)}>Cancelar</Button>
            <Button type="submit" disabled={processing}>{instancia ? "Guardar cambios" : "Crear"}</Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  )
}
