# Gestión de Ganadores

## Cómo se evita que un cartón gane dos veces

Un cartón gana **una sola vez por sorteo**, en todas sus instancias. Los ganadores se guardan en la tabla `ganadores`; no hay una marca en los inscriptos. Se los descarta en tres momentos:

| Momento | Qué se descarta | Dónde |
|---|---|---|
| Al limpiar y cargar participantes | Los cartones que ya ganaron en cualquier instancia del sorteo | `CleanParticipantesAction` |
| Al sortear, antes de consultar el generador | Los que ganaron en otra instancia después de armada la lista | `ExecuteSorteoAction::descartarGanadores()` |
| Al ganar | El cartón ganador, de la lista de su instancia | `ExecuteSorteoAction` |

El descarte al sortear ocurre con la instancia y el sorteo bloqueados, así que vale también para sorteos simultáneos. El tamaño y el SHA-256 de la lista que guarda `sorteo_audits` son los de la lista ya descartada: la que se sorteó.

Un cartón compartido por varias personas gasta un solo premio. El cartón que gana en un sorteo puede ganar en otro sorteo distinto.

El detalle técnico está en `nucleo-sorteador-rng.md`.

## Resetear ganadores

Si necesitas empezar un nuevo ciclo de sorteos (por ejemplo, nuevo año), puedes resetear todos los ganadores. El reseteo general no alcanza a los sorteos ocultos: conservan sus ganadores.

**Es irreversible:** borra a los ganadores, reabre las instancias y vacía sus listas, que hay que volver a limpiar y cargar. Se rechaza si algún premio ya fue entregado. Queda en el log quién lo hizo.

Se hace desde **Participantes → Resetear Ganadores**, con sesión iniciada.
