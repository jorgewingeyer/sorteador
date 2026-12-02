# Resetear Ganadores

Borra a los ganadores de un sorteo, o de todos los visibles, para volver a sortear.

## Qué hace

En una única transacción, con las instancias bloqueadas (`app/Actions/Sorteo/ResetearGanadores.php`):

1. Se rechaza si algún premio ya fue **entregado**.
2. Borra a los ganadores (`ganadores`).
3. Reabre las instancias: vuelven a `pendiente`.
4. Vacía sus listas (`participantes_sorteo`). Hay que volver a prepararlas antes de sortear: **Preparar lista** en la página del sorteo, o **Limpiar y Cargar Participantes** en la instancia.
5. Deja registro en el log de quién lo hizo, cuándo y cuántos ganadores borró.

**Es irreversible.** No borra inscriptos, importaciones, premios asignados ni la auditoría de los sorteos (`sorteo_audits`).

El reseteo general no alcanza a los sorteos **ocultos**: conservan sus ganadores.

## Cómo se usa

En **Participantes**, con sesión iniciada: **Resetear Ganadores**, elegir un sorteo o "Todos los sorteos visibles" y **Confirmar Reset**.

## Endpoint

`POST /sorteo/resetear-ganadores`, con sesión y token CSRF.

```json
{ "sorteo_id": 5 }
```

`sorteo_id` es obligatorio. Para resetear todos los visibles hay que enviarlo como `null` de forma explícita.

| Respuesta | Cuándo |
|---|---|
| 200 | Reseteado, o no había ganadores. Incluye `message` y `ganadores_reseteados` |
| 400 | Hay premios entregados. Incluye `error` |
| 422 | `sorteo_id` falta, no es un número o no existe |

## Archivos

| Archivo | Función |
|---|---|
| `app/Actions/Sorteo/ResetearGanadores.php` | Lógica |
| `app/Http/Requests/Sorteo/ResetearGanadoresRequest.php` | Validación |
| `resources/js/hooks/useResetWinners.ts` | Llamada desde la interfaz |
| `resources/js/components/ResetWinnersDialog.tsx` | Diálogo |
| `tests/Feature/Actions/ResetearGanadoresTest.php` | Pruebas |
