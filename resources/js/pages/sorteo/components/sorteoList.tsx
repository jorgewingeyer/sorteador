import { useCallback, useEffect, useMemo, useRef, useState } from "react"
import PageSection from "@/components/PageSection"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { Alert, AlertDescription } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Pagination, PaginationContent, PaginationItem, PaginationLink, PaginationNext, PaginationPrevious } from "@/components/ui/pagination"
import sorteo from "@/routes/sorteo"
import { participantes } from "@/routes"
import { router } from "@inertiajs/react"
import { type SorteoItem, type SorteoListProps, type SorteoListResponse } from "@/types/sorteo"
import { ArrowLeft, ArrowUpDown, ChevronDown, ChevronUp, EyeOff } from "lucide-react"
import { Switch } from "@/components/ui/switch"
import { postJson } from "@/lib/http"
import SorteoController from "@/actions/App/Http/Controllers/SorteoController"
import type { PremioListResponse } from "@/types/premios"
import InstanciasList from "./InstanciasList"
import React from "react"

export default function SorteoList({ listSorteos }: SorteoListProps & { premios?: PremioListResponse | null }) {
  const [data, setData] = useState<SorteoListResponse | null>(listSorteos ?? null)
  const [page, setPage] = useState<number>(listSorteos?.meta?.current_page ?? 1)
  const [perPage] = useState<number>(listSorteos?.meta?.per_page ?? 10)
  const [sort, setSort] = useState<"nombre" | "created_at">("created_at")
  const [direction, setDirection] = useState<"asc" | "desc">("desc")
  const [showHidden, setShowHidden] = useState<boolean>(false)
  const [loading, setLoading] = useState<boolean>(false)
  const [error, setError] = useState<string | null>(null)
  const [visibilityError, setVisibilityError] = useState<string | null>(null)
  const [saving, setSaving] = useState<boolean>(false)
  const lastRequest = useRef(0)
  const [expandedRows, setExpandedRows] = useState<Set<number>>(new Set())

  const toggleRow = (id: number) => {
    const next = new Set(expandedRows)
    if (next.has(id)) {
      next.delete(id)
    } else {
      next.add(id)
    }
    setExpandedRows(next)
  }

  const query = useMemo(
    () => ({ page, per_page: perPage, sort, direction, ocultos: showHidden ? 1 : 0 }),
    [page, perPage, sort, direction, showHidden],
  )

  const fetchList = useCallback(async () => {
    const request = ++lastRequest.current
    setLoading(true)
    setError(null)
    try {
      const url = sorteo.list.url({ query })
      const res = await fetch(url, { headers: { Accept: "application/json" } })
      const json = (await res.json()) as SorteoListResponse
      if (request === lastRequest.current) setData(json)
    } catch {
      if (request === lastRequest.current) setError("No se pudieron cargar los sorteos.")
    } finally {
      if (request === lastRequest.current) setLoading(false)
    }
  }, [query])

  useEffect(() => {
    fetchList()
  }, [fetchList])

  useEffect(() => {
    const handler = () => {
      fetchList()
    }
    window.addEventListener('sorteo:refresh', handler)
    return () => {
      window.removeEventListener('sorteo:refresh', handler)
    }
  }, [fetchList])

  const toggleSort = (column: "nombre" | "created_at") => {
    if (sort === column) {
      setDirection((d) => (d === "asc" ? "desc" : "asc"))
    } else {
      setSort(column)
      setDirection("asc")
    }
  }

  const items: SorteoItem[] = data?.data ?? []
  const meta = data?.meta
  const hiddenCount = data?.total_ocultos ?? 0

  const switchView = (hidden: boolean) => {
    setShowHidden(hidden)
    setPage(1)
    setVisibilityError(null)
    setData((prev) => (prev ? { ...prev, data: [] } : null))
  }

  const toggleVisibility = async (item: SorteoItem) => {
    setSaving(true)
    setVisibilityError(null)
    try {
      await postJson(
        sorteo.toggleVisibility.url(item.id),
        { is_hidden: !item.is_hidden },
        "No se pudo cambiar la visibilidad del sorteo.",
      )
      if (items.length === 1 && page > 1) {
        setPage(page - 1)
      } else {
        await fetchList()
      }
    } catch (e) {
      setVisibilityError(e instanceof Error ? e.message : "No se pudo cambiar la visibilidad del sorteo.")
      fetchList()
    } finally {
      setSaving(false)
    }
  }

  const toggleStatus = async (item: SorteoItem, checked: boolean) => {
    setData((prev) => {
      if (!prev) return null
      const updated = prev.data.map((d) => {
        if (d.id === item.id) return { ...d, is_active: checked }
        return d
      })
      return { ...prev, data: updated }
    })

    try {
        const def = SorteoController.toggleStatus.post({ sorteo: item.id })
        router.post(def.url, { is_active: checked }, {
            preserveState: true,
            preserveScroll: true,
            // Activar un sorteo desactiva los demás: hay que traer el estado de todos
            onSuccess: () => fetchList(),
            onError: (errors) => {
                console.error("Error al cambiar estado:", errors)
                // Revert optimistic update
                fetchList()
            }
        })
    } catch (e) {
        console.error("Error inesperado:", e)
        fetchList()
    }
  }

  return (
    <PageSection
      title={showHidden ? "Sorteos ocultos" : "Lista de Sorteos"}
      description={
        showHidden
          ? "Conservan todos sus datos: participantes, ganadores, entregas y auditoría."
          : "Mantén un registro de todos los sorteos programados."
      }
      size="xl"
    >
      <div className="space-y-4">
        {(showHidden || hiddenCount > 0) && (
          <div className="flex justify-end">
            <Button variant="outline" size="sm" onClick={() => switchView(!showHidden)}>
              {showHidden ? <ArrowLeft className="h-4 w-4" /> : <EyeOff className="h-4 w-4" />}
              {showHidden ? "Volver a la lista" : `Ver ocultos (${hiddenCount})`}
            </Button>
          </div>
        )}
        {visibilityError && (
          <Alert variant="destructive">
            <AlertDescription>{visibilityError}</AlertDescription>
          </Alert>
        )}
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead className="w-[50px]"></TableHead>
              <TableHead>
                <Button variant="ghost" onClick={() => toggleSort("nombre")}>
                  Nombre
                  <ArrowUpDown className="ml-2 h-4 w-4" />
                </Button>
              </TableHead>
              <TableHead>
                  Descripción
              </TableHead>
              <TableHead>
                <Button variant="ghost" onClick={() => toggleSort("created_at")}>
                  Creado
                  <ArrowUpDown className="ml-2 h-4 w-4" />
                </Button>
              </TableHead>
              <TableHead>Estado</TableHead>
              <TableHead className="text-right">Acciones</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            {loading && (
              <TableRow>
                <TableCell colSpan={6}>Cargando...</TableCell>
              </TableRow>
            )}
            {error && !loading && (
              <TableRow>
                <TableCell colSpan={6}>{error}</TableCell>
              </TableRow>
            )}
            {!loading && !error && items.length === 0 && (
              <TableRow>
                <TableCell colSpan={6}>{showHidden ? "No hay sorteos ocultos." : "No hay sorteos disponibles."}</TableCell>
              </TableRow>
            )}
            {items.map((item) => (
              <React.Fragment key={item.id}>
                <TableRow className={expandedRows.has(item.id) ? "border-b-0 bg-muted/50" : ""}>
                  <TableCell>
                     <Button variant="ghost" size="sm" className="h-6 w-6 p-0" onClick={() => toggleRow(item.id)}>
                       {expandedRows.has(item.id) ? <ChevronUp className="h-4 w-4" /> : <ChevronDown className="h-4 w-4" />}
                     </Button>
                  </TableCell>
                  <TableCell className="font-medium">{item.nombre}</TableCell>
                  <TableCell>{item.descripcion}</TableCell>
                  <TableCell>{item.created_at ? new Date(item.created_at).toLocaleDateString() : '-'}</TableCell>
                  <TableCell>
                    <div className="flex items-center gap-2">
                      <Switch
                         checked={item.is_active}
                         disabled={item.is_hidden}
                         onCheckedChange={(v) => toggleStatus(item, v)}
                       />
                      <Badge variant={item.is_active ? 'default' : 'secondary'}>
                        {item.is_active ? 'Activo' : 'Inactivo'}
                      </Badge>
                    </div>
                  </TableCell>
                  <TableCell className="text-right">
                    <Button
                      variant="ghost"
                      size="sm"
                      onClick={() => {
                        const url = participantes({ query: { sorteo_id: String(item.id) } }).url
                        router.visit(url, { preserveScroll: true })
                      }}
                    >
                      Ver Inscriptos
                    </Button>
                    <Button
                      variant="ghost"
                      size="sm"
                      disabled={item.is_active || saving}
                      title={item.is_active ? "Desactívalo antes de ocultarlo" : undefined}
                      onClick={() => toggleVisibility(item)}
                    >
                      {item.is_hidden ? "Mostrar" : "Ocultar"}
                    </Button>
                  </TableCell>
                </TableRow>
                {expandedRows.has(item.id) && (
                  <TableRow>
                    <TableCell colSpan={6} className="p-0">
                      <InstanciasList 
                        sorteoId={item.id} 
                        instancias={item.instancias ?? []} 
                        limit={item.instancias_por_sorteo}
                      />
                    </TableCell>
                  </TableRow>
                )}
              </React.Fragment>
            ))}
          </TableBody>
        </Table>

        {meta && meta.last_page > 1 && (
          <Pagination>
            <PaginationContent>
              <PaginationItem>
                <PaginationPrevious
                  href="#"
                  onClick={(e) => {
                    e.preventDefault()
                    setPage((p) => Math.max(1, p - 1))
                  }}
                />
              </PaginationItem>
              {meta.links.slice(1, -1).map((l, idx) => (
                <PaginationItem key={`${l.label}-${idx}`}>
                  {l.url ? (
                    <PaginationLink
                      href="#"
                      isActive={l.active}
                      onClick={(e) => {
                        e.preventDefault()
                        const num = Number(l.label)
                        if (!Number.isNaN(num)) setPage(num)
                      }}
                    >
                      {l.label}
                    </PaginationLink>
                  ) : (
                    <PaginationLink href="#" onClick={(e) => e.preventDefault()}>{l.label}</PaginationLink>
                  )}
                </PaginationItem>
              ))}
              <PaginationItem>
                <PaginationNext
                  href="#"
                  onClick={(e) => {
                    e.preventDefault()
                    setPage((p) => Math.min(meta.last_page, p + 1))
                  }}
                />
              </PaginationItem>
            </PaginationContent>
          </Pagination>
        )}
      </div>
    </PageSection>
  )
}
