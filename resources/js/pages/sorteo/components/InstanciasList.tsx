import { useState } from "react"
import { Button } from "@/components/ui/button"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { Link } from "@inertiajs/react"
import { InstanciaSorteoItem } from "@/types/sorteo"
import { Pencil, Plus } from "lucide-react"
import InstanciaFormDialog from "./InstanciaFormDialog"

interface InstanciasListProps {
  sorteoId: number
  instancias: InstanciaSorteoItem[]
  limit: number
}

export default function InstanciasList({ sorteoId, instancias, limit }: InstanciasListProps) {
  const [creating, setCreating] = useState(false)
  const [editing, setEditing] = useState<InstanciaSorteoItem | null>(null)

  const canCreate = instancias.length < limit

  const refreshList = () => window.dispatchEvent(new CustomEvent('sorteo:refresh'))

  return (
    <div className="p-4 bg-muted/50 rounded-md">
      <div className="flex justify-between items-center mb-4">
        <h4 className="text-sm font-semibold">
            Instancias del Sorteo ({instancias.length}/{limit})
        </h4>
        <Button 
            size="sm" 
            variant="outline" 
            onClick={() => setCreating(true)}
            disabled={!canCreate}
            title={!canCreate ? "Se ha alcanzado el límite de instancias para este sorteo" : "Crear nueva instancia"}
        >
          <Plus className="w-4 h-4 mr-2" />
          Nueva Instancia
        </Button>
      </div>

      <div className="rounded-md border bg-background">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>Nombre</TableHead>
              <TableHead>Fecha Ejecución</TableHead>
              <TableHead>Estado</TableHead>
              <TableHead className="text-right">Acciones</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {instancias.length === 0 ? (
              <TableRow>
                <TableCell colSpan={4} className="text-center text-muted-foreground h-24">
                  No hay instancias creadas.
                </TableCell>
              </TableRow>
            ) : (
              instancias.map((instancia) => (
                <TableRow key={instancia.id}>
                  <TableCell className="font-medium">{instancia.nombre}</TableCell>
                  <TableCell>{instancia.fecha_ejecucion}</TableCell>
                  <TableCell>
                    <span className={`inline-flex items-center rounded-full px-2 py-1 text-xs font-medium ring-1 ring-inset ${
                      instancia.estado === 'finalizada' 
                        ? 'bg-green-50 text-green-700 ring-green-600/20' 
                        : 'bg-yellow-50 text-yellow-800 ring-yellow-600/20'
                    }`}>
                      {instancia.estado}
                    </span>
                  </TableCell>
                  <TableCell className="text-right">
                    {instancia.estado !== 'finalizada' && (
                      <Button variant="ghost" size="sm" onClick={() => setEditing(instancia)}>
                        <Pencil className="w-4 h-4 mr-2" />
                        Editar
                      </Button>
                    )}
                    <Link href={`/instancias/${instancia.id}`}>
                        <Button variant="ghost" size="sm">Ver</Button>
                    </Link>
                  </TableCell>
                </TableRow>
              ))
            )}
          </TableBody>
        </Table>
      </div>

      <InstanciaFormDialog open={creating} onOpenChange={setCreating} sorteoId={sorteoId} onSaved={refreshList} />

      {editing && (
        <InstanciaFormDialog
          key={editing.id}
          open
          onOpenChange={() => setEditing(null)}
          sorteoId={sorteoId}
          instancia={editing}
          onSaved={refreshList}
        />
      )}
    </div>
  )
}
