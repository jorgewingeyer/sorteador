# Cambios en el flujo del sorteo

Compara el flujo anterior (commit `e1cab08`) con el actual, al 2 de diciembre de 2026.

## 1. Qué no cambió: la elección del ganador

| Elemento | Estado |
|---|---|
| Generador: `random_int()` a través de `RandomizerContract` y `CryptographicRandomizer` | Archivos idénticos |
| `randomInt(0, total - 1)`, una sola vez por sorteo | Igual |
| Consulta que elige el cartón: ordenar por `id`, saltar `randomIndex`, tomar 1 | Igual |
| Orden de los premios: de la posición más alta a la más baja | Igual |
| El cartón que gana sale de la lista de su instancia y no vuelve a ganar en ella | Igual |

`ExecuteSorteoAction.php` sí se modificó, pero **alrededor** de esa elección: bloqueo, validaciones, conteo de premios, titulares, auditoría (commit `7a61346`) y descarte de los cartones que ganaron en otra instancia.

## 2. El flujo actual, paso a paso

1. **Importar el padrón.** La cola lo procesa en bloques. Cada bloque cuenta una sola vez.
2. **Limpiar y cargar participantes.** Arma la lista con los cartones del último padrón, sin los ganadores anteriores, y guarda con qué importación se armó. Se ejecuta sola al completarse una importación y al crear una instancia, para las instancias que no empezaron. Si la instancia ya tiene ganadores, un padrón nuevo no la toca: hay que ejecutarla a mano. También se puede ejecutar a mano en cualquier momento.
3. **Iniciar el sorteo** desde la administración o desde la pantalla principal. El servidor revisa que se pueda sortear, entrega un **turno** y avisa a las pantallas.
4. **Cuenta regresiva** (3, 2, 1, ¡YA!) en todas las pantallas principales abiertas, en cualquier computadora.
5. **Sorteo**, al terminar la cuenta. Ocurre en una única transacción, con la instancia y el sorteo bloqueados. Antes de contar la lista, calcular su SHA-256 y llamar al generador, saca los cartones que ya ganaron en otra instancia del mismo sorteo.
6. **Resultado.** Las pantallas muestran el cartón ganador y la administración suma al ganador a la lista, sin refrescar.
7. **Cierre.** Si se agotaron los premios, la instancia finaliza y la pantalla pasa a la siguiente instancia pendiente.

## 3. Antes y ahora

| Tema | Antes | Ahora |
|---|---|---|
| Quién puede sortear | Cualquiera, sin iniciar sesión | Solo usuarios con sesión y token CSRF |
| Registro de usuarios | Abierto | Cerrado |
| Puertas de entrada | Dos: `api/sorteo/realizar` e `instancias/{id}/execute` | Una: `iniciar` y luego `realizar` |
| Sorteos simultáneos | Posibles: en la prueba, 8 ganadores para 1 premio | Se atienden de a uno por sorteo: 1 ganador |
| Mientras se sortea | Sin bloqueo | Turno de 10 segundos, de un solo uso, por sorteo |
| Sorteo desde la administración | Sorteaba al instante; la cuenta regresiva solo aparecía en otra pestaña del mismo navegador y la misma dirección | Dispara la cuenta en todas las pantallas, en cualquier computadora, y sortea al terminarla |
| Ganador en la administración | Aparecía solo si se sorteaba desde ahí | Aparece siempre, sin refrescar |
| Sorteo que no se puede realizar | Cuenta regresiva y después un error | Se avisa antes; la pantalla no cambia |
| Cartón compartido por varias personas | Gastaba un premio por persona | Gasta un solo premio, con una sola entrega |
| Titulares que ganan | También los de padrones viejos | Solo los del padrón vigente |
| Cartón que ganó en otra instancia del mismo sorteo | Podía volver a ganar si la lista ya estaba armada | Se descarta al sortear |
| Preparación de la lista | A mano, en cada instancia | Automática al completarse la importación y al crear la instancia; misma limpieza (`CleanParticipantesAction`), también a mano |
| Premios de la instancia | Se cargaban de a uno | Además, se pueden guardar juntos en varias instancias; se rechaza si alguna finalizó o ya tiene ganadores, y queda registro de quién los cambió |
| Cantidad de instancias | Se fijaba al crear el sorteo | Sin límite |
| Lista armada con un padrón anterior | Se aceptaba | Se rechaza hasta volver a limpiar |
| Sorteo inactivo | Se podía sortear | Se rechaza |
| Sorteos activos | Con activaciones simultáneas podían quedar varios | Queda uno solo |
| Antes de la fecha programada | Se podía sortear | Se rechaza hasta ese día (ese día, a cualquier hora) |
| Instancia finalizada | Se podía limpiar y cambiar premios | No se puede modificar |
| Quitar un premio ya sorteado | Borraba al ganador y su entrega | No se puede |
| Resetear ganadores | Borraba entregas y la instancia quedaba cerrada | Se rechaza si hay entregas; si no, reabre la instancia |
| Nombre y fecha de la instancia | No se podían corregir | Se editan hasta que finaliza, con registro de quién los cambió |
| Auditoría | Cartón, tamaño de la lista, índice sorteado, usuario y hora | Además, el padrón usado y el SHA-256 de la lista exacta |

## 4. El turno

- Se pide con `POST /api/sorteo/iniciar` y se usa en `POST /api/sorteo/realizar`.
- Dura 10 segundos: cubre la cuenta regresiva (3,7 s) y el tiempo de mostrar el resultado.
- Sirve para un solo sorteo. Vencido, usado o de otra instancia, se rechaza.
- Es uno por sorteo, porque todas sus instancias comparten la pantalla.
- Si el sorteo se rechaza, se libera y las pantallas vuelven al inicio.
- **No interviene en la elección:** decide quién puede ejecutar el sorteo, no quién gana.

## 5. La sincronización de las pantallas

- Cada pantalla consulta una vez por segundo `GET /api/pantalla`, sin sesión ni cookies.
- La respuesta contiene solo lo que se ve en pantalla: nombres, sorteo en curso, cartón y premio. **No incluye el turno ni datos personales.**
- Al abrir una pantalla no se repite un sorteo ya mostrado.
- Si la respuesta se pierde o llega tarde, el ganador igual se muestra.
- Si quien inició el sorteo se desconecta antes de realizarlo, la pantalla vuelve al inicio sin avisos.
- La pantalla toma sola los cambios de sorteo, instancia o nombre.

## 6. Cómo verificar un sorteo

`sorteo_audits.snapshot_data` guarda:

| Campo | Uso |
|---|---|
| `random_index_selected` | Índice que devolvió el generador |
| `import_log_id` | Padrón con el que se armó la lista |
| `pool_sha256` | SHA-256 de la lista: un cartón por línea (terminada en salto de línea), ordenada por `id`, tomado **antes** de consultar el generador |

Con la lista ordenada se recalcula el SHA-256 y se comprueba que en la posición `random_index_selected` (contando desde 0) está el cartón ganador.

## 7. Archivos involucrados

| Archivo | Función |
|---|---|
| `app/Services/Randomizer/CryptographicRandomizer.php` | Generador. **Sin cambios** |
| `app/Contracts/RandomizerContract.php` | Contrato del generador. **Sin cambios** |
| `app/Actions/Sorteo/ExecuteSorteoAction.php` | Ejecuta el sorteo. Cambió alrededor de la elección |
| `app/Actions/Sorteo/TurnoDeSorteo.php` | Turno. Nuevo |
| `app/Actions/Sorteo/VerificarSorteoPosible.php` | Revisión previa. La validación que decide sigue en `ExecuteSorteoAction`. Nuevo |
| `app/Actions/Sorteo/SorteoEnVivo.php` | Estado que siguen las pantallas. Nuevo |
| `app/Actions/Sorteo/SorteoEnPantalla.php` | Sorteo e instancia que se muestran. Nuevo |
| `app/Actions/Participantes/CleanParticipantesAction.php` | Arma la lista. Modificado |
| `app/Http/Controllers/SorteoController.php` | `iniciar` y `realizar` |
| `app/Http/Controllers/PantallaController.php` | `GET /api/pantalla`. Nuevo |

## 8. Pruebas realizadas

| Prueba | Resultado |
|---|---|
| 8 procesos sorteando a la vez la misma instancia en PostgreSQL | 1 ganador (antes, 8) |
| 8 procesos sorteando a la vez 8 instancias del mismo sorteo, con las listas ya armadas y el índice fijado en 0 | 8 cartones distintos (antes, el mismo cartón en las 8) |
| 8 pedidos de turno a la vez en PostgreSQL | 1 turno, 7 rechazos, en 3 rondas |
| Uniformidad, 10.000 sorteos sobre 10 cartones, descartando al ganador de otra instancia | chi² 9,79 (límite al 5 %: 16,92); el descartado, 0 veces |
| Sorteo con 88.700 cartones y un descarte | Hash de los 88.699 restantes e índice recalculados: coinciden |
| Sorteo iniciado en la administración, sin aviso local entre pestañas | La pantalla arrancó la cuenta y mostró al ganador; la administración lo sumó sin refrescar |
| Sorteo iniciado desde otra sesión, fuera del navegador | Pantalla y administración lo siguieron |
| Sorteo abandonado a mitad | La pantalla volvió al inicio sin avisos |
| 5 activaciones simultáneas en PostgreSQL, en 3 rondas | 1 sorteo activo (antes, 5) |
| Suite automática | 281 pruebas en SQLite y en PostgreSQL |

Las pruebas de uniformidad, de 8 procesos y de 88.700 cartones se repitieron sobre el `ExecuteSorteoAction` actual, con el descarte incluido.

Pendiente de probar en el lugar: el sonido y la pantalla física.

## 9. Uso en una transmisión

1. En la computadora que se transmite, abrir la pantalla principal **sin iniciar sesión** (por ejemplo, en una ventana de incógnito): así no se ven el botón de sortear ni el acceso al panel.
2. Hacer **un clic en cualquier parte** de esa pantalla: los navegadores bloquean el sonido hasta que haya una interacción.
3. En otra computadora o ventana, iniciar sesión, abrir la instancia y presionar **Ejecutar Sorteo**.
4. Entre un sorteo y el siguiente, esperar a que el botón se vuelva a encender (10 segundos desde el inicio).
