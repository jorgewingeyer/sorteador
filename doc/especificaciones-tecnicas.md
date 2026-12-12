# Sorteador: especificaciones técnicas

Lotería Chaqueña. Documento para la evaluación de GLI.
Diciembre de 2026.

## Contenido

1. [Alcance](#1-alcance)
2. [Identificación del software](#2-identificación-del-software)
3. [Arquitectura](#3-arquitectura)
4. [Modelo de datos](#4-modelo-de-datos)
5. [Del padrón a la lista del sorteo](#5-del-padrón-a-la-lista-del-sorteo)
6. [Generador de números aleatorios](#6-generador-de-números-aleatorios)
7. [Procedimiento del sorteo](#7-procedimiento-del-sorteo)
8. [Concurrencia](#8-concurrencia)
9. [Auditoría y verificación](#9-auditoría-y-verificación)
10. [Operaciones posteriores al sorteo](#10-operaciones-posteriores-al-sorteo)
11. [Acceso y seguridad](#11-acceso-y-seguridad)
12. [Pantallas en vivo](#12-pantallas-en-vivo)
13. [Fallas y recuperación](#13-fallas-y-recuperación)
14. [Ensayos](#14-ensayos)
15. [Limitaciones conocidas](#15-limitaciones-conocidas)

## 1. Alcance

El Sorteador selecciona al azar un número de cartón entre los cartones habilitados de un padrón y lo asigna a un premio. Este documento describe cómo se arma la lista de cartones, cómo se genera el número aleatorio, cómo se obtiene el ganador, qué se registra y cómo se comprueba un resultado.

El sistema no vende cartones, no cobra ni paga. El padrón llega como archivo CSV, generado fuera del sistema.

## 2. Identificación del software

| Componente | Versión |
|---|---|
| Código fuente | Commit `fc18e43` de la rama `main` |
| PHP | 8.2 o posterior. Desarrollo y ensayos: 8.4.18 |
| Laravel Framework | 12.75.0 |
| Laravel Fortify | 1.32.1 |
| Inertia (servidor) | 2.0.11 |
| Interfaz | React 19 |
| Base de datos | PostgreSQL. Ensayos: versión 14 |

Datos del servidor de producción, a completar por el responsable:

| Dato | Valor |
|---|---|
| Sistema operativo y versión | |
| Versión exacta de PHP | |
| Versión exacta de PostgreSQL | |
| Dirección del sistema | |
| Responsable técnico | |

Archivos que intervienen en el resultado y su SHA-256 en el commit indicado:

| Archivo | SHA-256 |
|---|---|
| `app/Contracts/RandomizerContract.php` | `7fa4cc72474f5fb4458fb8b3f41e56e1807f83cab2790554cbc7fb29b3c72dfc` |
| `app/Services/Randomizer/CryptographicRandomizer.php` | `8ffb6e147a98842b6d4128a38fc69b8bd150649caab1b262aace620f7f8fd481` |
| `app/Providers/AppServiceProvider.php` | `c8ac52ecd7c85516a00b0126821a7ae9faa6c176f18935e0382848de230feed0` |
| `app/Actions/Sorteo/ExecuteSorteoAction.php` | `0ec14d5d53eab74610725c1cae335f8918e33a83e5733b844af4d6e97e150d79` |
| `app/Actions/Participantes/CleanParticipantesAction.php` | `097ab550fcb6197fd9f1cb170723a1477527cb2dfd35d5df3e57192afabfb26f` |
| `app/Actions/Participantes/PrepararListas.php` | `1d95e750486dd88b4a36d3bbdd89694440488a10ebfaa2108a80a2fc10747e53` |
| `app/Actions/Participantes/EnsureLatestImportCompleted.php` | `44c54f10f78571745871e5bb5c638be929a18442d971123b133770a6ca577f31` |
| `app/Actions/Sorteo/TurnoDeSorteo.php` | `5788c4dd904b136316535e3a8e75edb97df3e3645c52063878fc7fbff0c4e0aa` |
| `app/Actions/Sorteo/VerificarSorteoPosible.php` | `153e51d64cd7798c9c4935dc4ae1aa7abcad490a3a789c021afeadbf7fbadea5` |
| `app/Http/Controllers/SorteoController.php` | `6b7ee3e34848e0c93110f8f9b0cacbe760ff182741255fa446a8cd508540b49f` |
| `app/Jobs/ProcessCsvChunk.php` | `c951ba632b5f9c77b6aba5e60f0e4ad9a76e83eabd714faad5337bfb90a84810` |

Se comprueban en el servidor con `sha256sum <archivo>`.

## 3. Arquitectura

Es una aplicación web. El navegador muestra la interfaz y envía pedidos; toda la lógica del sorteo se ejecuta en el servidor. Ningún dato enviado por el navegador interviene en la elección del ganador: el pedido solo indica qué instancia se sortea y el turno otorgado.

| Parte | Función |
|---|---|
| Interfaz (React) | Panel de administración y pantalla principal |
| Aplicación (Laravel) | Validaciones, sorteo y registro |
| Base de datos (PostgreSQL) | Padrón, listas, ganadores y auditoría |
| Cola de trabajos | Importa los CSV y prepara las listas en segundo plano |
| Caché compartida | Turno y estado en vivo. Se guarda en la base de datos |

La cola y la caché no intervienen en la elección del ganador.

## 4. Modelo de datos

| Tabla | Contenido |
|---|---|
| `sorteos` | Sorteo: nombre, si está activo (`is_active`), si se ocultó de los listados, cuándo (`hidden_at`), y el diseño de la pantalla principal (`diseno`). Sin diseño propio, el sorteo usa el diseño general |
| `instancias_sorteo` | Cada fecha del sorteo: fecha programada, estado (`pendiente` o `finalizada`) y la importación con la que se armó su lista (`import_log_id`) |
| `premios` | Catálogo de premios |
| `premio_instancia` | Premios de cada instancia: posición y cantidad. La posición no se repite dentro de una instancia |
| `import_logs` | Importaciones del padrón: archivo, filas, estado, errores, usuario y fecha |
| `inscriptos` | Personas del padrón con su cartón y la última importación en la que figuraron. La combinación de sorteo, documento y cartón es única |
| `participantes_sorteo` | Lista de cartones de cada instancia. Un cartón figura una sola vez por instancia |
| `ganadores` | Ganadores: cartón, titular, premio, posición, usuario y fecha |
| `entregas_premios` | Entregas registradas. Una por ganador |
| `sorteo_audits` | Registro de cada sorteo realizado |
| `ajustes_pantalla` | Diseño general de la pantalla principal y si reproduce sonido. Tiene una sola fila |

Ocultar un sorteo no borra información ni cambia su funcionamiento: deja de aparecer en los listados y no se puede activar hasta volver a mostrarlo.

## 5. Del padrón a la lista del sorteo

### 5.1 Importación

El archivo CSV se lee completo y se divide en bloques de hasta 1.000 filas, que procesa la cola (`ProcessCsvChunk`). Se aceptan coma o punto y coma como separador, y UTF-8, ISO-8859-1 o Windows-1252 como codificación.

Cada fila requiere documento, nombre y número de cartón. Las que no cumplen se descartan y quedan anotadas en la importación con su número de línea y el motivo. Las repetidas no generan un segundo inscripto.

Los bloques están numerados y cada uno se contabiliza una sola vez, aunque la cola lo entregue más de una vez. Las filas y los contadores de un bloque se guardan en la misma transacción.

Una importación está *completa* cuando la suma de filas incorporadas y descartadas alcanza el total del archivo. Mientras la última importación del sorteo está en proceso o incompleta, no se puede sortear ni armar la lista. Una importación nueva invalida a las que no terminaron.

### 5.2 Lista de la instancia

La lista se arma con `CleanParticipantesAction`, dentro de una transacción y con la instancia bloqueada:

1. Se rechaza si la instancia finalizó o si la última importación no está completa.
2. Se borra la lista anterior de la instancia.
3. Se toman los números de cartón, sin repetir, de los inscriptos que figuran en la última importación.
4. Se excluyen los cartones que ya ganaron en cualquier instancia del mismo sorteo.
5. Se guardan en `participantes_sorteo`, junto con la importación utilizada.

El proceso es automático al completarse una importación y al crear una instancia (`PrepararListas`), para las instancias pendientes sin ganadores. También puede ejecutarse a mano. Una instancia que ya tiene ganadores no se modifica sola.

Como cada cartón figura una sola vez, tener más de un titular o aparecer varias veces en el archivo no aumenta sus posibilidades.

## 6. Generador de números aleatorios

La única fuente de azar del sorteo es la función `random_int()` de PHP, a través de una clase de una sola línea:

```php
class CryptographicRandomizer implements RandomizerContract
{
    public function randomInt(int $min, int $max): int
    {
        return random_int($min, $max);
    }
}
```

`AppServiceProvider` asocia el contrato `RandomizerContract` con esa clase. El contrato existe para poder sustituir el generador en las pruebas automáticas; en el sistema en funcionamiento no hay otra implementación.

El [manual de PHP](https://www.php.net/manual/es/function.random-int.php) define a `random_int()` como una función que devuelve un entero criptográficamente seguro y seleccionado de manera uniforme dentro del rango, con ambos extremos incluidos. Obtiene los datos del sistema operativo, en este orden de prioridad:

| Sistema | Fuente |
|---|---|
| Linux | `getrandom()`; si no está disponible, `/dev/urandom` |
| FreeBSD 12 o posterior | `getrandom()`; si no está disponible, `/dev/urandom` |
| Windows | CNG |
| macOS | `CCRandomGenerateBytes()` |

El programa no fija semillas ni guarda el estado del generador. Si el sistema operativo no puede proveer datos aleatorios, PHP lanza una excepción y el sorteo no se realiza.

Se usa en una sola línea, una vez por sorteo:

```php
$randomIndex = $this->randomizer->randomInt(0, $totalParticipantes - 1);
```

Otros usos de azar en el código no intervienen en el resultado: el identificador del turno (`Str::random`) y efectos visuales y de sonido del navegador (`Math.random`).

## 7. Procedimiento del sorteo

`ExecuteSorteoAction` realiza todo el procedimiento en una única transacción de base de datos, en este orden:

1. Bloquea la instancia (`SELECT ... FOR UPDATE`) y rechaza si ya finalizó.
2. Bloquea el sorteo y rechaza si no está activo.
3. Rechaza si todavía no llegó el día programado. Ese día se puede sortear a cualquier hora (zona horaria de Argentina).
4. Rechaza si la última importación no está completa.
5. Saca de la lista los cartones que ganaron en otra instancia del sorteo después de armada.
6. Cuenta los cartones de la lista. Rechaza si no hay ninguno o si la lista se armó con una importación anterior a la vigente.
7. Determina el premio: el de posición más alta que tenga unidades sin sortear. Se sortea del último puesto al primero.
8. Calcula el SHA-256 de la lista, en el mismo orden que usa la selección.
9. Obtiene el índice: `randomInt(0, N - 1)`, donde N es la cantidad de cartones.
10. Toma el cartón que ocupa ese lugar en la lista ordenada por `id`, contando desde cero.
11. Registra como ganadores a todos los titulares de ese cartón en la importación vigente.
12. Saca el cartón de la lista de la instancia.
13. Si no quedan unidades por sortear, marca la instancia como finalizada.
14. Guarda el registro de auditoría.

Si cualquier paso falla, la transacción se deshace por completo y no queda ganador ni registro. El procedimiento no se reintenta: cada pedido consulta al generador una vez como máximo.

La probabilidad de cada cartón de la lista es 1/N. Con varios premios en una misma instancia, el cartón que gana sale de la lista y los siguientes se sortean entre los restantes.

## 8. Concurrencia

La instancia y el sorteo quedan bloqueados hasta el final de la transacción. Dos sorteos simultáneos, sean de la misma instancia o de instancias distintas del mismo sorteo, se atienden de a uno, y el segundo ve el resultado del primero.

Además, antes de sortear hay que obtener un turno (`POST /api/sorteo/iniciar`). Dura 10 segundos, sirve para un solo sorteo y bloquea a los demás usuarios. Cubre la cuenta regresiva de 3,7 segundos y la presentación del resultado. El sorteo se realiza con `POST /api/sorteo/realizar`, que exige el turno. Si el sorteo se rechaza, el turno se libera.

El turno evita superposiciones en la transmisión. No interviene en la elección, y la integridad de los datos no depende de él sino de los bloqueos de la base.

La activación de sorteos también se atiende de a una, de modo que queda uno solo activo.

## 9. Auditoría y verificación

### 9.1 Qué se registra

Cada sorteo guarda un registro en `sorteo_audits`, en la misma transacción que el ganador:

| Campo | Contenido |
|---|---|
| `instancia_sorteo_id` | Instancia sorteada |
| `winning_carton_number` | Cartón ganador |
| `participants_pool_size` | Cantidad de cartones de la lista (N) |
| `user_id` | Usuario que lo realizó |
| `created_at` | Fecha y hora |
| `execution_time_ms` | Duración |
| `snapshot_data.random_index_selected` | Índice que devolvió el generador |
| `snapshot_data.pool_sha256` | SHA-256 de la lista |
| `snapshot_data.import_log_id` | Importación con la que se armó la lista |
| `snapshot_data.premio`, `posicion_sorteo` | Premio y posición |
| `snapshot_data.ganadores_ids` | Registros creados en `ganadores` |

El registro de la aplicación (`storage/logs/laravel.log`) anota, con el usuario que las hizo, las modificaciones de sorteos, de instancias y de premios en varias instancias, el ocultamiento de sorteos y el reseteo de ganadores. También anota la preparación de listas y los cartones descartados.

### 9.2 Cómo comprobar un sorteo

El SHA-256 se calcula sobre la lista con un cartón por línea, cada uno seguido de un salto de línea, ordenada por `id`. Para comprobar un sorteo se exporta la lista antes de realizarlo (reemplazar los números de instancia y de sorteo):

```sql
SELECT p.carton_number
FROM participantes_sorteo p
WHERE p.instancia_sorteo_id = 2
  AND p.carton_number NOT IN (
    SELECT g.carton_number
    FROM ganadores g
    JOIN instancias_sorteo i ON i.id = g.instancia_sorteo_id
    WHERE i.sorteo_id = 1)
ORDER BY p.id;
```

```
psql -At -f lista.sql > lista.txt
```

Después del sorteo:

```sql
SELECT winning_carton_number, participants_pool_size,
       snapshot_data->>'random_index_selected' AS indice,
       snapshot_data->>'pool_sha256' AS sha256
FROM sorteo_audits
WHERE instancia_sorteo_id = 2
ORDER BY id DESC LIMIT 1;
```

El sorteo es correcto si se cumplen las tres condiciones:

1. La cantidad de líneas de `lista.txt` es igual a `participants_pool_size`.
2. `sha256sum lista.txt` es igual a `pool_sha256`.
3. La línea número `indice + 1` es el cartón ganador.

Si la lista no se exportó antes, se puede reconstruir a partir de lo que quedó en `participantes_sorteo`: se reinserta el cartón ganador en la posición del índice. Con varios sorteos se procede del último al primero. La reconstrucción solo es posible si entre esos sorteos no se volvió a armar la lista ni se descartaron cartones por haber ganado en otra instancia; si ocurrió, el SHA-256 no coincide. Por eso se recomienda exportarla antes.

## 10. Operaciones posteriores al sorteo

**Entrega.** Se registran fecha, nombre y documento de quien recibe, observaciones y una foto opcional, que se guarda en un directorio privado. Hay una entrega por cartón y premio, aunque el cartón tenga varios titulares. El sistema emite un comprobante en PDF.

**Edición.** El nombre y la fecha de una instancia se pueden corregir hasta que finaliza. Los premios ya sorteados no se pueden quitar, y los premios de una instancia con ganadores no se pueden reemplazar.

**Reseteo de ganadores.** Borra a los ganadores de un sorteo, reabre sus instancias y vacía sus listas. Se rechaza si algún premio fue entregado. No borra `sorteo_audits`: el registro de los sorteos realizados se conserva.

## 11. Acceso y seguridad

Son públicas la pantalla principal, las pantallas de ingreso y recuperación de contraseña, y la consulta del estado en vivo, que no contiene datos personales. Lo demás exige sesión iniciada. Los pedidos que modifican datos llevan protección CSRF.

| Control | Detalle |
|---|---|
| Alta de usuarios | Cerrada; la realiza el equipo técnico |
| Baja de usuarios | Deshabilitada en el sistema, para conservar quién realizó cada sorteo |
| Contraseñas | Guardadas con bcrypt; 8 caracteres como mínimo |
| Intentos de ingreso | 5 por minuto por correo y dirección IP |
| Segundo factor | TOTP, optativo por usuario; 5 intentos por minuto |
| Sesión | 120 minutos de inactividad |
| Perfiles | Uno solo: todo usuario puede realizar todas las operaciones |

En producción corresponde `APP_ENV=production`, `APP_DEBUG=false`, HTTPS y `SESSION_SECURE_COOKIE=true`.

## 12. Pantallas en vivo

Cada pantalla consulta una vez por segundo `GET /api/pantalla`. La respuesta contiene el nombre del sorteo activo y de la instancia, el estado del sorteo en curso (inicio, cartón ganador, premio y posición) y la presentación: diseño y sonido. No incluye el turno, nombres ni documentos. La página principal recibe además la cantidad de cifras del cartón más largo de la lista, con la que prepara la animación.

La pantalla es solo de presentación. Si está cerrada, sin conexión o atrasada, el sorteo se realiza igual y el resultado queda registrado.

### 12.1 Diseños

El diseño de la pantalla se elige en el panel: uno general y, en forma optativa, uno propio de cada sorteo, que tiene prioridad sobre el general. El diseño define la animación de la cuenta regresiva y del resultado, los colores y los efectos de sonido. No interviene en el sorteo.

| Regla | Detalle |
|---|---|
| Número mostrado | La animación muestra el cartón que devolvió el servidor, tal como figura en el padrón. No muestra ningún número antes de recibirlo |
| Números largos | Los cartones de más de siete cifras que contienen solo cifras se muestran en grupos de tres. La separación es solo visual |
| Cartones que no se dibujan cifra por cifra | Las animaciones que dibujan cifra por cifra admiten de 1 a 18 cifras. Cualquier otro cartón, por ejemplo uno con letras, se muestra como texto completo, sin reemplazar ningún carácter |
| Cambio de diseño | Se aplica entre sorteos. Si llega durante un sorteo o con un ganador en pantalla, se aplica al cerrar el ganador o al comenzar el sorteo siguiente. Lo mismo vale cuando cambia la cantidad de cifras de los cartones |
| Equipo sin WebGL 2 | Los diseños en tres dimensiones se reemplazan por su versión en dos dimensiones o, si no la tienen, por el diseño Clásico |
| Falla de un diseño | Si un diseño no se puede cargar, falla durante la animación o no muestra el resultado dentro de los 6 segundos de recibido, la pantalla usa el diseño Clásico. Lo mismo ocurre si el navegador pierde el acceso a la placa de video, en cualquier momento, también con el ganador en pantalla |

Cada cambio de los ajustes de la pantalla queda en el registro de la aplicación con el usuario y los valores anterior y nuevo. El cambio del diseño de un sorteo queda en el registro de modificaciones del sorteo.

La vista previa (`GET /pantalla/vista-previa/{diseño}`) exige sesión iniciada. Representa un sorteo de muestra con números generados en el navegador, que no provienen del padrón. No pide turno, no consulta el estado en vivo, no registra nada y no afecta a las pantallas abiertas.

## 13. Fallas y recuperación

| Situación | Resultado |
|---|---|
| Error durante el sorteo | La transacción se deshace. No hay ganador ni registro y el turno se libera |
| Corte antes de confirmar la transacción | Igual que el caso anterior |
| Corte después de confirmarla | El sorteo es válido y está registrado; figura en la pantalla de la instancia |
| Quien inició el sorteo se desconecta en la cuenta regresiva | El sorteo no se realiza. El turno vence a los 10 segundos |
| Doble clic o pedido repetido | El turno ya usado se rechaza |
| Corte durante una importación | La importación queda sin completar y no se puede sortear |
| Cola detenida | Las importaciones y las listas automáticas esperan; los sorteos no se ven afectados |

## 14. Ensayos

Ensayos internos del 2 de diciembre de 2026, sobre el código identificado en la sección 2. No reemplazan a los de un laboratorio.

### 14.1 Generador

Se ensayó `CryptographicRandomizer` generando números entre 0 y 9. Con 10 valores posibles, el estadístico chi cuadrado tiene 9 grados de libertad: su valor esperado es 9 y, si la distribución es uniforme, supera 16,92 en el 5 % de los casos.

Se hicieron 400.008 corridas de 10.000 números, 4.000 millones en total:

| Medida | Resultado | Esperado |
|---|---|---|
| Promedio de chi cuadrado | 9,0006 | 9 |
| Corridas con 16,92 o más | 19.813 | 19.993,8 |
| Corridas con 21,67 o más | 3.918 | 3.994,4 |
| Corridas con 27,88 o más | 400 | 399,6 |
| Chi cuadrado del total | 7,30 (p = 0,61) | |
| Mayor desvío respecto del 10 % | 0,0007 puntos porcentuales | |

Sobre 996 millones de pares de números consecutivos, el segundo repitió al primero 99.605.199 veces; se esperaban 99.600.000 (z = 0,55).

### 14.2 Sorteo completo

Se realizaron 100 corridas de 10.000 sorteos con `ExecuteSorteoAction`, un millón en total, sobre una lista de 11 cartones de la que se descarta al ganador de otra instancia. Cada sorteo se deshizo antes del siguiente para partir siempre de la misma lista.

| Medida | Resultado | Esperado |
|---|---|---|
| Promedio de chi cuadrado | 8,81 | 9 |
| Mínimo y máximo | 2,84 y 20,41 | |
| Corridas por encima de 16,92 | 4 | 5 |
| Suma de los chi cuadrado | p = 0,66 | |
| Acumulado por posición | 4,72 (p = 0,86) | 9 |
| Mayor desvío respecto del 10 % | 0,041 puntos porcentuales | |
| Pares consecutivos (99 grados de libertad) | p = 0,75 | |
| Repeticiones consecutivas | 100.598 (z = 2,03) | 99.990 |

En cada uno de los sorteos se comprobó que el cartón ganador fuera el que ocupa la posición del índice generado. No hubo diferencias: el programa no altera la distribución del generador. El cartón descartado no salió en ningún caso.

Estos ensayos se hicieron en macOS con PHP 8.4.18 y SQLite. El generador toma los datos del sistema operativo, de modo que deben repetirse en el servidor de producción.

### 14.3 Concurrencia y verificación

Sobre PostgreSQL 14, con procesos independientes:

| Ensayo | Resultado |
|---|---|
| 8 procesos sortean a la vez la misma instancia, con un premio | 1 ganador; los demás se rechazan |
| 8 procesos sortean a la vez 8 instancias del mismo sorteo, con el índice fijado en 0 | 8 cartones distintos |
| 8 pedidos de turno a la vez, en 3 rondas | 1 otorgado y 7 rechazados en cada ronda |
| 5 activaciones a la vez, en 3 rondas | 1 sorteo activo en cada ronda |
| Sorteo con 88.700 cartones y un descarte | 88.699 cartones en la lista. El SHA-256 y el cartón del índice coinciden con la lista exportada. Duración: 0,14 s |
| Procedimiento de la sección 9.2, con 500 cartones | Las tres condiciones se cumplen, con la lista exportada y con la reconstruida |

La suite automática tiene 281 pruebas, que se ejecutan en SQLite y en PostgreSQL con cada cambio.

## 15. Limitaciones conocidas

- Hay un único perfil de usuario. No se separan las funciones de carga, sorteo y entrega.
- El segundo factor es optativo.
- La activación de sorteos, la preparación manual de una lista y el agregado o quite de un premio en una sola instancia no registran al usuario que los hizo.
- `sorteo_audits` es una tabla común: el sistema no ofrece ninguna función para modificarla, pero quien administre la base de datos puede hacerlo. La integridad depende del control de acceso al servidor y de sus copias de respaldo.
- La auditoría guarda el SHA-256 de la lista y no la lista completa. Para una comprobación posterior se recomienda exportarla (sección 9.2).
- El registro de la aplicación es un archivo de texto, sin rotación ni firma en la configuración predeterminada.
- El sistema toma el padrón tal como lo recibe: no comprueba que los cartones hayan sido vendidos ni la identidad de los titulares.
