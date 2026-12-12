import { useCallback, useEffect, useMemo, useRef, useState } from "react"
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table"
import { Alert, AlertDescription } from "@/components/ui/alert"
import { Badge } from "@/components/ui/badge"
import { Button } from "@/components/ui/button"
import { Pagination, PaginationContent, PaginationItem, PaginationLink, PaginationNext, PaginationPrevious } from "@/components/ui/pagination"
import sorteo from "@/routes/sorteo"
import { formatFechaHora } from "@/lib/fechas"
import { Link } from "@inertiajs/react"
import { type SorteoItem, type SorteoListProps, type SorteoListResponse } from "@/types/sorteo"
import { ArrowLeft, ArrowUpDown, EyeOff } from "lucide-react"
import { postJson } from "@/lib/http"
import { pasoDeSorteo, TONO_CLASES } from "../utils/pasos"

export default function SorteoList({ listSorteos }: SorteoListProps) {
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

  return (
    <section aria-label={showHidden ? "Sorteos ocultos" : "Lista de sorteos"} className="space-y-4">
        {showHidden && (
          <p className="text-sm text-muted-foreground">
            Los sorteos ocultos conservan todos sus datos: participantes, ganadores, entregas y auditoría.
          </p>
        )}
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
        <div className="rounded-xl border">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>
                  <Button variant="ghost" onClick={() => toggleSort("nombre")}>
                    Sorteo
                    <ArrowUpDown className="h-4 w-4" />
                  </Button>
                </TableHead>
                <TableHead>Qué falta</TableHead>
                <TableHead>Próxima fecha</TableHead>
                <TableHead className="text-right">Acciones</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {loading && items.length === 0 && (
                <TableRow>
                  <TableCell colSpan={4} className="px-4">Cargando...</TableCell>
                </TableRow>
              )}
              {error && !loading && (
                <TableRow>
                  <TableCell colSpan={4} className="px-4">{error}</TableCell>
                </TableRow>
              )}
              {!loading && !error && items.length === 0 && (
                <TableRow>
                  <TableCell colSpan={4} className="px-4">{showHidden ? "No hay sorteos ocultos." : "No hay sorteos disponibles."}</TableCell>
                </TableRow>
              )}
              {items.map((item) => {
                const paso = item.resumen ? pasoDeSorteo(item.resumen, item.modalidad) : null
                const finalizado = item.resumen?.paso === "finalizada"
                const cantidad = item.instancias?.length ?? 0

                return (
                  <TableRow key={item.id}>
                    <TableCell className="px-4 py-3">
                      <div className="flex flex-wrap items-center gap-2">
                        <Link href={sorteo.show.url(item.id)} className="text-base font-semibold hover:underline">{item.nombre}</Link>
                        {item.is_active && <Badge>Activo</Badge>}
                      </div>
                      <div className="text-muted-foreground">{cantidad === 1 ? "1 instancia" : `${cantidad} instancias`}</div>
                    </TableCell>
                    <TableCell className={paso ? TONO_CLASES[paso.tono] : undefined}>{paso?.texto}</TableCell>
                    <TableCell className="text-muted-foreground">
                      {item.resumen?.proxima ? formatFechaHora(item.resumen.proxima) : "—"}
                    </TableCell>
                    <TableCell className="px-4 text-right">
                      <div className="flex justify-end gap-2">
                        <Button
                          variant="ghost"
                          size="sm"
                          disabled={item.is_active || saving}
                          title={item.is_active ? "Desactívalo antes de ocultarlo" : undefined}
                          onClick={() => toggleVisibility(item)}
                        >
                          {item.is_hidden ? "Mostrar" : "Ocultar"}
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                          <Link href={sorteo.show.url(item.id)}>{finalizado || item.is_hidden ? "Abrir" : "Continuar"}</Link>
                        </Button>
                      </div>
                    </TableCell>
                  </TableRow>
                )
              })}
            </TableBody>
          </Table>
        </div>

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
    </section>
  )
}
