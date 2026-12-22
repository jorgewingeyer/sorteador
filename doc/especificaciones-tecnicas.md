# Sorteador: especificaciones técnicas

Lotería Chaqueña. Documento para la evaluación de GLI.
Diciembre de 2026.

## Contenido

1. [Alcance](#1-alcance)
2. [Identificación del software](#2-identificación-del-software)
3. [Arquitectura](#3-arquitectura)
4. [Modelo de datos](#4-modelo-de-datos)
5. [Del origen a la lista del sorteo](#5-del-origen-a-la-lista-del-sorteo)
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

El Sorteador selecciona al azar un participante de una lista y lo asigna a un premio. Cada sorteo tiene una de dos modalidades, que se elige al crearlo:

| Modalidad | Participante | Origen de la lista |
|---|---|---|
| Padrón | Número de cartón | Archivo CSV con los titulares de cada cartón |
| Estímulo Poceada | Ticket de apuesta, identificado por su número | Archivos de texto con los tickets vendidos, uno por día |

Este documento describe cómo se arma la lista en cada modalidad, cómo se genera el número aleatorio, cómo se obtiene el ganador, qué se registra y cómo se comprueba un resultado. La generación del número y la selección del ganador son las mismas en las dos modalidades; cambian el origen de los participantes y las reglas que arman la lista.

El sistema no vende cartones ni tickets, no cobra ni paga. Los archivos de origen se generan fuera del sistema.

## 2. Identificación del software

| Componente | Versión |
|---|---|
| Código fuente | Commit `f0c86b4` de la rama `main` |
| PHP | 8.4 o posterior. Desarrollo: 8.5.13. Ensayos: 8.4.18 y 8.5.13 (sección 14) |
| Laravel Framework | 13.46.0 |
| Laravel Fortify | 1.45.0 |
| Inertia (servidor) | 2.0.28 |
| Interfaz | React 19 |
| Base de datos | PostgreSQL 18. Ensayos: versión 18.1 (sección 14.4); los de la sección 14.3, sobre la versión 14 |

Datos del servidor de producción, a completar por el responsable:

| Dato | Valor |
|---|---|
| Sistema operativo y versión | |
| Versión exacta de PHP | |
| Versión exacta de PostgreSQL | |
| Dirección del sistema | |
| Responsable técnico | |
| Commit publicado y fecha | |

Archivos que deciden quién participa y quién gana, con su SHA-256 en el commit indicado:

| Archivo | Función | SHA-256 |
|---|---|---|
| `app/Contracts/RandomizerContract.php` | Contrato del generador | `7fa4cc72474f5fb4458fb8b3f41e56e1807f83cab2790554cbc7fb29b3c72dfc` |
| `app/Services/Randomizer/CryptographicRandomizer.php` | Generador (`random_int`) | `8ffb6e147a98842b6d4128a38fc69b8bd150649caab1b262aace620f7f8fd481` |
| `app/Providers/AppServiceProvider.php` | Asocia el contrato con el generador | `c8ac52ecd7c85516a00b0126821a7ae9faa6c176f18935e0382848de230feed0` |
| `app/Actions/Sorteo/ExecuteSorteoAction.php` | Procedimiento del sorteo (sección 7) | `7bef33ecf22278e4f95f5e6944be2c97f392a49728ab1d39cbcea7cd71676744` |
| `app/Actions/Sorteo/ReglasDeModalidad.php` | Reglas de cada modalidad: origen, exclusiones, vigencia de la lista y registro del ganador | `450fafe9a777fef4f4ce133a6f8259913930a9248b61555ef5f5f8a2f6f90f11` |
| `app/Actions/Sorteo/VerificarSorteoPosible.php` | Revisión previa al turno | `4b2c2434283d7b44a1f795e038443209253f24662eda26db7390271307cbaec3` |
| `app/Actions/Sorteo/TurnoDeSorteo.php` | Turno (sección 8) | `372d47c9a2ca8c29af65cbda9a6f7c2bcc53b6eda59a3fbb6bdabd1ec77f8bd1` |
| `app/Http/Controllers/SorteoController.php` | Pedidos de turno y de sorteo | `935795f43f23b418e393580b659b70bb4634b8de172ebee23fa66c413590002a` |
| `app/Actions/Participantes/ImportParticipantesFromCSV.php` | Padrón: recepción del CSV | `71e80959bfe2210bd624fc1ea0f2c41d0dadbea6917b4a492fb0e26b9792a545` |
| `app/Actions/Participantes/Transformers/CsvParticipanteTransformer.php` | Padrón: lectura de cada fila | `4325966f35a3656e1afe46b0b3a8b79c4f5e63e8a7ac70deb76e36e3228b269e` |
| `app/Actions/Participantes/Validators/ParticipanteRowValidator.php` | Padrón: validación de cada fila | `f6e48a4326b572fd64b9c56e61fc9fc84e28b2b902b16e8ff533fdd8f9cf3855` |
| `app/Jobs/ProcessCsvChunk.php` | Padrón: incorporación de cada bloque | `c951ba632b5f9c77b6aba5e60f0e4ad9a76e83eabd714faad5337bfb90a84810` |
| `app/Actions/Participantes/EnsureLatestImportCompleted.php` | Padrón: importación completa | `44c54f10f78571745871e5bb5c638be929a18442d971123b133770a6ca577f31` |
| `app/Actions/Participantes/CleanParticipantesAction.php` | Padrón: lista de la instancia | `097ab550fcb6197fd9f1cb170723a1477527cb2dfd35d5df3e57192afabfb26f` |
| `app/Actions/Participantes/PrepararListas.php` | Armado automático de listas | `0f4640fbf9ee06b3be972cc3d1dc605e3e53f5ac5527cb8744028c45df2f91fe` |
| `app/Actions/Poceada/LeerLineaPoceada.php` | Estímulo Poceada: lectura de cada línea | `c63e4cbdfd496d34a28cdcb5ebdbfbb83ee07eace9f47089c79470b8868863ed` |
| `app/Actions/Poceada/ImportarArchivoPoceada.php` | Estímulo Poceada: recepción y guarda del archivo | `a6807f9051ccb8f74313299f19e04ff6d92c3083ac6881687c48807412e7314e` |
| `app/Jobs/ProcesarBloquePoceada.php` | Estímulo Poceada: incorporación de cada bloque y repetidos | `015aca9f48d314aea451960ceb18276af5860493054e47dbc48bd36d8b7d64fe` |
| `app/Actions/Poceada/ConfirmarImportacionPoceada.php` | Estímulo Poceada: confirmación | `9394839ab97cd0e1dd6f582e6a45bb1dc1fd90544d9e04bb878bbc8b3c0f985b` |
| `app/Actions/Poceada/DescartarImportacionPoceada.php` | Estímulo Poceada: descarte | `6f0d81efa8ec96f94372d148c59be6246fbd15b8812d3bb806d9bbb79fdeab83` |
| `app/Actions/Poceada/ArmarListaPoceada.php` | Estímulo Poceada: lista de la instancia | `ec61a5a0e3f1367741993998de6a888fd13a10027fc0f827acc0e9655cc43089` |
| `app/Jobs/PrepararListasDeSorteo.php` | Trabajo de la cola que arma las listas | `562ade2358b90c8d791d2549443605a2367a6ea7bd497f34d9cba517f5ab90b6` |
| `app/Models/InstanciaSorteo.php` | Instancia; arma la final al terminar la última diaria | `1da84964356aa09d217086d0cc54535ca062ef10db7ff2a646526ea5633c5f6f` |
| `app/Actions/Verificacion/VerificarAuditoria.php` | Verificación de auditorías (sección 9.2) | `d6c12900eb376dee5dcd0300d3d78203c02306b5a1d0abf7d2d49a4a3e9c51b6` |
| `app/Actions/Verificacion/TicketsDeLosArchivosPoceada.php` | Verificación: lectura de los archivos guardados | `8714745a06c7c580da47c9d4ac2a2fec630bef7c0edc87ae4f7f46b71e5f7041` |
| `app/Console/Commands/VerificarSorteo.php` | Comando `sorteo:verificar` | `dd3e6f7ea461f28b9fa47234444a3307a378f61bc45be7506065537b33ac766f` |

Se comprueban en el servidor con `sha256sum <archivo>`.

Para identificar el código completo que interviene en el funcionamiento, y no solo esos archivos, se calcula un único SHA-256 sobre todos los archivos de `app/`, `config/`, `database/migrations/`, `routes/` y `composer.lock`. Desde el directorio de la aplicación:

```
find app config database/migrations routes composer.lock -type f | LC_ALL=C sort | xargs sha256sum | sha256sum
```

En el commit indicado el resultado es `329b381953d3e6281e60c9738e7f0936e01a682de649ec826f351bfbb07e1e59`.

## 3. Arquitectura

Es una aplicación web. El navegador muestra la interfaz y envía pedidos; toda la lógica del sorteo se ejecuta en el servidor. Ningún dato enviado por el navegador interviene en la elección del ganador: el pedido solo indica qué instancia se sortea y el turno otorgado.

| Parte | Función |
|---|---|
| Interfaz (React) | Panel de administración y pantalla del sorteo |
| Aplicación (Laravel) | Validaciones, sorteo y registro |
| Base de datos (PostgreSQL) | Padrón, tickets, listas, ganadores y auditoría |
| Cola de trabajos | Procesa los archivos de origen y prepara las listas en segundo plano |
| Caché compartida | Turno y estado en vivo. Se guarda en la base de datos |
| Almacenamiento privado | Archivos de Estímulo Poceada y fotos de entregas, fuera del directorio público (`storage/app/private`) |
| Servicio de agencias de la Lotería | Servicio externo que informa la localidad de cada agencia y subagencia (sección 5.3) |

La cola, la caché y el servicio de agencias no intervienen en la elección del ganador. En Estímulo Poceada las listas solo las arma la cola o el comando de la sección 13: sin ellos no se puede sortear.

## 4. Modelo de datos

| Tabla | Contenido |
|---|---|
| `sorteos` | Sorteo: nombre, modalidad (`padron` o `poceada`), si está activo (`is_active`), si se ocultó de los listados, cuándo (`hidden_at`), el diseño de la pantalla del sorteo (`diseno`) y, en Estímulo Poceada, el diseño del extracto de ganadores (`diseno_extracto`: `clasico` o `navidad`) y el nombre y el cargo de quienes lo firman (`firmante_1_nombre`, `firmante_1_cargo`, `firmante_2_nombre` y `firmante_2_cargo`). Sin diseño propio, el sorteo usa el diseño general |
| `instancias_sorteo` | Cada fecha del sorteo: fecha programada, estado (`pendiente` o `finalizada`) y, en padrón, la importación con la que se armó su lista (`import_log_id`). En Estímulo Poceada, además: tipo (`diaria` o `final`), fecha de venta (`fecha_venta`), cuándo se armó la lista (`lista_armada_en`), las fechas de venta con que se armó la de la final (`lista_fechas_de_venta`) y el motivo si no se pudo armar (`lista_error`). Dos instancias de un mismo sorteo no comparten fecha de venta |
| `premios` | Catálogo de premios |
| `premio_instancia` | Premios de cada instancia: posición y cantidad. La posición no se repite dentro de una instancia |
| `import_logs` | Cargas de archivos de origen: nombre, SHA-256 del archivo, filas, estado, errores, usuario y fecha. En Estímulo Poceada, además: ubicación del archivo guardado, resumen por fecha de venta, quién y cuándo la confirmó o la descartó, y las fechas de venta cuyos tickets se descartaron al confirmarla (`fechas_descartadas`). Estados: `procesando`, `por_confirmar`, `completada`, `fallida` y `descartada` |
| `inscriptos` | Personas del padrón con su cartón y la última importación en la que figuraron. La combinación de sorteo, documento y cartón es única |
| `tickets_poceada` | Tickets de Estímulo Poceada: número de ticket, fecha y hora de venta, zona, agencia, subagencia, terminal, sorteo de la apuesta, transacción, importe, cantidad de apuestas, estado, carga de origen, línea del archivo y localidad del punto de venta (`localidad`, tomada de `agencias`; vacía si el punto de venta no figura). Un número de ticket figura una sola vez por sorteo |
| `agencias` | Catálogo de puntos de venta tomado del servicio de agencias de la Lotería: agencia, subagencia, zona, localidad, estado (`Activo`, `Inactivo` o `Baja`) y fecha de la última actualización (`sincronizada_en`). La combinación de agencia y subagencia es única. No guarda datos de titulares ni de colaboradores |
| `tickets_poceada_descartados` | Tickets descartados al confirmar una carga porque la diaria de su fecha de venta ya se había sorteado, con los mismos datos que `tickets_poceada`. No participan en ningún sorteo ni cuentan como cargados; se conservan para consultarlos |
| `participantes_sorteo` | Lista de cada instancia: números de cartón o de ticket. Cada uno figura una sola vez por instancia |
| `ganadores` | Ganadores: cartón o ticket, titular del padrón o ticket de Estímulo Poceada, premio, posición, usuario y fecha. En PostgreSQL una restricción exige uno de los dos, titular o ticket, y no ambos |
| `entregas_premios` | Entregas registradas. Una por ganador |
| `sorteo_audits` | Registro de cada sorteo realizado y, si un reseteo lo anuló, cuándo y por qué registro |
| `registro_acciones` | Acciones excepcionales: reseteo de ganadores, cierre de una instancia, quite del último premio pendiente y eliminación de una diaria, y el alta, el restablecimiento de contraseña, la desactivación y la reactivación de cuentas. Con el usuario, la fecha, el motivo cuando se pide, la cuenta afectada (`cuenta_id`) y el detalle de lo afectado |
| `users` | Cuentas del panel: nombre, correo, contraseña (bcrypt), segundo factor, si es el administrador (`es_administrador`), si debe cambiar la contraseña al ingresar (`debe_cambiar_contrasena`) y desde cuándo está desactivada (`desactivada_en`). Un índice único parcial impide más de un administrador. Las cuentas no se borran |
| `ajustes_pantalla` | Diseño general de la pantalla del sorteo y si reproduce sonido. Tiene una sola fila |

Ocultar un sorteo no borra información ni cambia su funcionamiento: deja de aparecer en los listados y no se puede activar hasta volver a mostrarlo.

## 5. Del origen a la lista del sorteo

### 5.1 Padrón: importación

El archivo CSV se lee completo y se divide en bloques de hasta 1.000 filas, que procesa la cola (`ProcessCsvChunk`). Se aceptan coma o punto y coma como separador, y UTF-8, ISO-8859-1 o Windows-1252 como codificación. Se guarda el SHA-256 del archivo recibido.

Cada fila requiere documento, nombre y número de cartón. Las que no cumplen se descartan y quedan anotadas en la importación con su número de línea y el motivo. Las repetidas no generan un segundo inscripto.

Los bloques están numerados y cada uno se contabiliza una sola vez, aunque la cola lo entregue más de una vez. Las filas y los contadores de un bloque se guardan en la misma transacción.

Una importación está *completa* cuando la suma de filas incorporadas y descartadas alcanza el total del archivo. Mientras la última importación del sorteo está en proceso o incompleta, no se puede sortear ni armar la lista. Una importación nueva invalida a las que no terminaron.

### 5.2 Padrón: lista de la instancia

La lista se arma con `CleanParticipantesAction`, dentro de una transacción y con la instancia bloqueada:

1. Se rechaza si la instancia finalizó o si la última importación no está completa.
2. Se borra la lista anterior de la instancia.
3. Se toman los números de cartón, sin repetir, de los inscriptos que figuran en la última importación.
4. Se excluyen los cartones que ya ganaron en cualquier instancia del mismo sorteo.
5. Se guardan en `participantes_sorteo`, junto con la importación utilizada.

El proceso es automático al completarse una importación y al crear una instancia (`PrepararListas`), para las instancias pendientes sin ganadores. También puede ejecutarse a mano. Una instancia que ya tiene ganadores no se modifica sola.

Como cada cartón figura una sola vez, tener más de un titular o aparecer varias veces en el archivo no aumenta sus posibilidades.

### 5.3 Estímulo Poceada: archivo de tickets

Cada archivo es de texto, con un ticket por línea en campos de ancho fijo. El registro ocupa 103 caracteres; después solo se admiten espacios de relleno, hasta 1.024 caracteres. Se aceptan fin de línea `\r\n` o `\n` y la marca BOM de UTF-8.

El archivo puede ocupar hasta 300 MB. PHP (`upload_max_filesize` y `post_max_size`) y el servidor web (`client_max_body_size`) deben aceptar al menos 310 MB; si aceptan menos, rige el límite menor, que la zona de carga indica.

La zona de carga envía el archivo comprimido con gzip, si el navegador lo permite; si no, lo envía sin comprimir. Al recibirlo, el servidor lo descomprime y lo recorre una sola vez: lo copia al almacenamiento privado, calcula su SHA-256 y ubica los bloques. Lo que se guarda, su SHA-256 y su tamaño son los del archivo original sin comprimir, con su SHA-256 como nombre. El límite de 300 MB rige también para el archivo descomprimido.

El archivo se procesa en la cola en bloques de 10.000 líneas (`ProcesarBloquePoceada`). Los tickets de cada bloque se guardan de una vez: en PostgreSQL con PHP 8.4 o posterior, con `COPY`; si no, con `INSERT`. Si alguno ya está cargado en el sorteo, el índice único de sorteo y número de ticket rechaza el bloque entero: se deshace ese intento y el bloque se guarda apartando los repetidos.

Se rechaza al subirlo si:

- el sorteo no es de modalidad Estímulo Poceada;
- hay otro archivo del sorteo en proceso o sin confirmar;
- el mismo archivo (mismo SHA-256) ya está cargado y no fue descartado;
- está vacío;
- la final ya tiene ganadores;
- hay un sorteo en curso (sección 8);
- llegó comprimido y está dañado, incompleto o tiene más de un tramo comprimido.

Cada línea se clasifica así (`LeerLineaPoceada`):

| Línea | Tratamiento |
|---|---|
| Vacía | Se ignora |
| Estado `A` (anulado) | Se descarta |
| Estado `R` (reimpreso) o en blanco | Se incorpora como ticket |
| Incompleta, más larga que el registro, con un estado desconocido, con un campo numérico que no lo es, con fecha u hora de venta inválidas o con un retorno de carro dentro de la línea | Error: se anota con el número de línea y el motivo |

Un número de ticket que ya figura en otra carga del sorteo, o antes en el mismo archivo, no se incorpora de nuevo: vale la primera aparición. Se anota como repetido, con la carga de la que ya venía.

Al terminar, la carga queda `por_confirmar` con un resumen: tickets por fecha de venta, anulados, reimpresos, errores por motivo y repetidos. Si un bloque falla después de sus reintentos, la carga queda `fallida`, con el motivo, y sus tickets no participan.

**Localidad del punto de venta.** El archivo trae la zona, la agencia y la subagencia de cada ticket, pero no la localidad. La localidad sale del servicio de agencias de la Lotería (`GET {REST_CLIENT}/gestionjuegos/rest/LoteriaAgenciasGet/`, con un token OAuth que se pide en `/gestionjuegos/oauth/access_token` con las credenciales `WS_CLIENT_ID`, `WS_USERNAME` y `WS_PASSWORD` del entorno). El servicio entrega todas las agencias y subagencias, incluidas las dadas de baja; de cada una se guardan en `agencias` la agencia, la subagencia, la zona, la localidad y el estado (`SincronizarAgencias`). Los datos de titulares y colaboradores que el servicio también entrega no se guardan. Un punto de venta que deja de figurar en el servicio se conserva.

Al recibir el archivo se encola, antes que sus bloques, una actualización del catálogo (`SincronizarAgenciasAlCargar`). Cada ticket toma la localidad del punto de venta con la misma agencia y subagencia. La zona no interviene: en algunos puntos de venta la del archivo difiere de la que informa el servicio. Al terminar la carga se completan desde el catálogo los tickets que quedaron sin localidad. Si el servicio no responde, la carga sigue con el catálogo que ya había y el desglose informa cuántos tickets quedaron sin localidad y de qué puntos de venta; el botón "Actualizar agencias" del panel y el comando `php artisan agencias:sincronizar` vuelven a consultar el servicio y completan los tickets sin localidad. La localidad que un ticket ya tiene no cambia. La localidad no interviene en las listas ni en el sorteo: solo se muestra.

### 5.4 Estímulo Poceada: confirmación y descarte

Los tickets de una carga participan solo después de que un usuario la confirma. Antes de confirmar, el panel muestra el resumen y, para cada fecha de venta, dónde jugarán sus tickets:

| Fecha de venta | Dónde juegan |
|---|---|
| La de una diaria pendiente | En esa diaria y en la final |
| La de una diaria ya sorteada | Solo en la final, o en ningún sorteo si al confirmar se descartan |
| El día adicional de la final (sección 5.5) | Solo en la final |
| Un día sin diaria, entre la primera diaria y la última | En ningún sorteo |
| Anterior a la primera diaria o posterior a la última | En ningún sorteo |

Una diaria ya se sorteó si finalizó o si tiene algún ganador. Si la carga trae tickets de una diaria ya sorteada, quien confirma elige qué hacer con ellos: sumarlos solo a la final o descartarlos. Al descartarlos esos tickets pasan de `tickets_poceada` a `tickets_poceada_descartados`, se confirma el resto de la carga y las fechas descartadas quedan en `import_logs.fechas_descartadas`. Un ticket descartado no cuenta como cargado: si llega en un archivo posterior, se incorpora con la fecha de venta que traiga.

El desglose de una carga confirmada muestra cuántos tickets se descartaron y detalla los primeros 100, por línea del archivo. La página Participantes de un sorteo Estímulo Poceada lista sus tickets, paginados y ordenados por número: los incorporados, los de cargas por confirmar y los descartados al confirmar, con filtros por carga, fecha de venta y número de ticket. Para cada ticket no descartado indica dónde juega, con las reglas de la tabla anterior; si la diaria de su fecha ya se sorteó, la jugó si su carga se confirmó a más tardar al armarse la lista de esa diaria, la misma regla con que la auditoría registra las cargas de una lista (sección 9.1), y si no, juega solo la final. Es solo de consulta: `ListarTicketsPoceada` no modifica datos.

El panel envía con la confirmación las fechas de venta que mostró con la diaria ya sorteada. `ConfirmarImportacionPoceada` las vuelve a calcular con las instancias y el sorteo bloqueados; si no coinciden, porque mientras tanto se sorteó o se reseteó una diaria, rechaza la confirmación y el panel muestra el desglose actualizado.

Al confirmar, quedan desactualizadas las listas pendientes y sin ganadores que la carga afecta (las diarias de sus fechas de venta y la final) y se encola su armado. Con la final sorteada no se confirma ni se sube ningún archivo.

Una carga por confirmar se puede descartar. Una confirmada solo se puede descartar si se cumplen todas estas condiciones:

- ninguna auditoría vigente la cita (sección 9.1);
- ninguno de sus tickets resultó ganador;
- ninguna carga vigente omitió tickets de esta por repetidos;
- no hay otra carga en proceso o sin confirmar.

Al descartarla se borran sus tickets y se desactualizan las listas que afectaba. El archivo queda guardado.

### 5.5 Estímulo Poceada: lista de la instancia

La lista se arma con `ArmarListaPoceada`, dentro de una transacción y con la instancia bloqueada:

1. Se rechaza si la instancia finalizó, si tiene ganadores o si es una diaria sin fecha de venta.
2. Se borra la lista anterior de la instancia.
3. Se toman los tickets de las cargas confirmadas (`completada`) del sorteo:
   - en una diaria, los vendidos en su fecha de venta;
   - en la final, los vendidos en la fecha de venta de cualquier diaria del sorteo, incluidos los que ganaron una diaria, y, si la final tiene fecha de venta, los vendidos ese día (su *día adicional*, optativo).
4. Se guardan en `participantes_sorteo` ordenados por número de ticket, y se comprueba que quedaron en ese orden.
5. Se anotan la fecha y hora del armado y, en la final, las fechas de venta utilizadas.

Un ticket vendido en otra fecha no participa en ningún sorteo. Cada ticket figura una sola vez y tiene la misma posibilidad, cualquiera sea su importe o su cantidad de apuestas.

El armado lo hace la cola (`PrepararListasDeSorteo`) al confirmar o descartar una carga, al crear o modificar una instancia, al finalizar o cerrar una diaria y después de un reseteo de ganadores. Arma las diarias pendientes y sin ganadores con la lista desactualizada y, cuando no queda ninguna diaria pendiente, la final. Una lista al día no se vuelve a armar, y mientras haya un archivo en proceso o sin confirmar no se arma ninguna. Crear, modificar o eliminar una diaria, o cambiar el día adicional de la final, desactualiza la final.

Si el armado falla, el motivo queda en la instancia (`lista_error`) y el panel lo muestra.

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

Otros usos de azar en el código no intervienen en el resultado: el identificador del turno (`Str::random`), la contraseña que generan el alta y el restablecimiento de cuentas, desde el panel o por consola (`Str::password`), y efectos visuales y de sonido del navegador (`Math.random`).

## 7. Procedimiento del sorteo

`ExecuteSorteoAction` realiza todo el procedimiento en una única transacción de base de datos, en este orden. Las reglas que dependen de la modalidad están en `ReglasDeModalidad`.

1. Bloquea la instancia (`SELECT ... FOR UPDATE`) y rechaza si ya finalizó.
2. Bloquea el sorteo y rechaza si no está activo.
3. Rechaza si todavía no llegó el día programado. Ese día se puede sortear a cualquier hora (zona horaria de Argentina).
4. Comprueba el origen de los participantes. En padrón, rechaza si la última importación no está completa. En Estímulo Poceada, rechaza si hay un archivo en proceso o sin confirmar y, en la final, si queda alguna diaria pendiente.
5. Saca de la lista a quien ya no puede ganar en la instancia. En padrón, los cartones que ganaron en otra instancia del sorteo después de armada la lista. En Estímulo Poceada, los tickets que ya ganaron en la misma instancia.
6. Cuenta los participantes de la lista (N). Rechaza si no hay ninguno o si la lista no está vigente: en padrón, si se armó con una importación anterior a la vigente; en Estímulo Poceada, si quedó desactualizada.
7. Determina el premio: el de posición más alta que tenga unidades sin sortear. Se sortea del último puesto al primero.
8. Calcula el SHA-256 de la lista, en el mismo orden que usa la selección.
9. Obtiene el índice: `randomInt(0, N - 1)`.
10. Toma el participante que ocupa ese lugar en la lista ordenada por `id`, contando desde cero.
11. Registra el ganador. En padrón, a todos los titulares de ese cartón en la importación vigente. En Estímulo Poceada, al ticket.
12. Saca al ganador de la lista de la instancia.
13. Si no quedan unidades por sortear, marca la instancia como finalizada.
14. Guarda el registro de auditoría.

Si cualquier paso falla, la transacción se deshace por completo y no queda ganador ni registro. El procedimiento no se reintenta: cada pedido consulta al generador una vez como máximo.

La probabilidad de cada participante de la lista es 1/N. Con varios premios en una misma instancia, el que gana sale de la lista y los siguientes se sortean entre los restantes. En padrón, un cartón gana como máximo un premio en todo el sorteo. En Estímulo Poceada, un ticket gana como máximo un premio por instancia: puede ganar en su diaria y también en la final.

## 8. Concurrencia

La instancia y el sorteo quedan bloqueados hasta el final de la transacción. Dos sorteos simultáneos, sean de la misma instancia o de instancias distintas del mismo sorteo, se atienden de a uno, y el segundo ve el resultado del primero.

Las operaciones que bloquean varias filas siguen siempre el mismo orden: primero las instancias, por `id`; después el sorteo, y por último la carga de archivo. Por eso un sorteo y una confirmación, un descarte o un armado de lista no se traban entre sí, y ninguno ve el trabajo del otro a medio hacer.

Además, antes de sortear hay que obtener un turno (`POST /api/sorteo/iniciar`). El turno sirve para un solo sorteo y bloquea cualquier otro sorteo del mismo sorteo, desde este u otro equipo:

| Momento | Duración del turno |
|---|---|
| Otorgado, durante la cuenta regresiva de 3,7 segundos | 10 segundos |
| En uso, mientras se ejecuta `POST /api/sorteo/realizar` | Hasta 120 segundos |
| Terminado, durante la presentación del resultado | 5 segundos |

Si el sorteo se rechaza o falla, el turno se libera.

Mientras hay un turno vigente se rechazan, con un aviso, las acciones que cambiarían la lista o el estado de ese sorteo: importar un padrón; subir, confirmar o descartar un archivo de Estímulo Poceada; preparar una lista; crear, modificar, cerrar o eliminar instancias; agregar o quitar premios de una instancia; activar, desactivar o modificar el sorteo, y resetear sus ganadores.

El turno evita superposiciones en la transmisión y con esas acciones. No interviene en la elección, y la integridad de los datos no depende de él sino de los bloqueos de la base.

La activación de sorteos también se atiende de a una, de modo que queda uno solo activo.

## 9. Auditoría y verificación

### 9.1 Qué se registra

Cada sorteo guarda un registro en `sorteo_audits`, en la misma transacción que el ganador:

| Campo | Contenido |
|---|---|
| `instancia_sorteo_id` | Instancia sorteada |
| `winning_carton_number` | Cartón o número de ticket ganador |
| `participants_pool_size` | Cantidad de participantes de la lista (N) |
| `user_id` | Usuario que lo realizó |
| `created_at` | Fecha y hora |
| `execution_time_ms` | Duración |
| `snapshot_data.random_index_selected` | Índice que devolvió el generador |
| `snapshot_data.pool_sha256` | SHA-256 de la lista |
| `snapshot_data.premio`, `posicion_sorteo` | Premio y posición |
| `snapshot_data.ganadores_ids` | Registros creados en `ganadores` |
| `snapshot_data.modalidad` | `padron` o `poceada` |
| `snapshot_data.import_log_id` | Padrón: importación con la que se armó la lista |
| `snapshot_data.tipo_instancia`, `fecha_venta` | Estímulo Poceada: tipo de instancia y fecha de venta |
| `snapshot_data.lista_armada_en` | Estímulo Poceada: fecha y hora del armado de la lista |
| `snapshot_data.importaciones` | Estímulo Poceada: cargas confirmadas cuando se armó la lista, con el nombre y el SHA-256 de cada archivo y, si al confirmarla se descartaron tickets de diarias ya sorteadas, sus `fechas_descartadas` |
| `snapshot_data.fechas_de_venta` | Final de Estímulo Poceada: fechas de venta con que se armó la lista |
| `anulada_en`, `anulada_por_accion_id` | Si un reseteo de ganadores anuló el sorteo: cuándo y qué registro de `registro_acciones` lo hizo |

Los registros de `sorteo_audits` no se borran. Un reseteo de ganadores los marca como anulados (sección 10).

`registro_acciones` guarda, con el usuario y la fecha, las acciones excepcionales de la sección 10: el reseteo de ganadores, con el motivo, cada ganador borrado y cada auditoría anulada; el cierre de una instancia, con el motivo y los premios que quedaron sin sortear; el quite del último premio pendiente de una instancia, y la eliminación de una diaria. También guarda las acciones sobre cuentas de la sección 11 (alta, restablecimiento de contraseña, desactivación y reactivación), con la cuenta afectada, su correo y nombre, y el origen: el panel, con el usuario administrador, o la consola, sin usuario. Nunca guarda contraseñas.

El registro de la aplicación (`storage/logs/laravel.log`) anota, con el usuario que las hizo, las modificaciones de sorteos, de instancias y de premios en varias instancias, el ocultamiento de sorteos, las acciones de `registro_acciones` y la confirmación y el descarte de archivos. También anota la preparación de listas y los participantes descartados.

### 9.2 Cómo comprobar un sorteo

El SHA-256 se calcula sobre la lista con un participante por línea, cada uno seguido de un salto de línea, ordenada por `id`. Un sorteo es correcto si se cumplen las tres condiciones:

1. La cantidad de líneas de la lista es igual a `participants_pool_size`.
2. `sha256sum` de la lista es igual a `pool_sha256`.
3. La línea número `indice + 1` es el ganador (`winning_carton_number`).

Los datos de la auditoría se obtienen después del sorteo:

```sql
SELECT id, winning_carton_number, participants_pool_size,
       snapshot_data->>'random_index_selected' AS indice,
       snapshot_data->>'pool_sha256' AS sha256,
       snapshot_data->>'lista_armada_en' AS lista_armada_en,
       snapshot_data->'importaciones' AS importaciones,
       snapshot_data->'fechas_de_venta' AS fechas_de_venta
FROM sorteo_audits
WHERE instancia_sorteo_id = 2
ORDER BY id;
```

**Padrón.** Se exporta la lista antes de realizar el sorteo (reemplazar los números de instancia y de sorteo):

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

Si la lista no se exportó antes, se puede reconstruir a partir de lo que quedó en `participantes_sorteo`: se reinserta el cartón ganador en la posición del índice. Con varios sorteos se procede del último al primero. La reconstrucción solo es posible si entre esos sorteos no se volvió a armar la lista ni se descartaron cartones por haber ganado en otra instancia; si ocurrió, el SHA-256 no coincide. Por eso se recomienda exportarla antes. El archivo CSV no se guarda: la lista no puede recalcularse desde él, aunque su SHA-256 queda en la importación.

**Estímulo Poceada.** En esta modalidad no se excluye a los ganadores de otras instancias: la final incluye a propósito a los ganadores de las diarias. La lista se exporta antes del sorteo así:

```sql
SELECT carton_number
FROM participantes_sorteo
WHERE instancia_sorteo_id = 2
ORDER BY id;
```

La lista también se puede recalcular después, de forma independiente, desde los tickets de las cargas que cita la auditoría:

```sql
SELECT t.id_ticket
FROM tickets_poceada t
WHERE t.sorteo_id = 1
  AND t.import_log_id IN (/* los id de snapshot_data.importaciones */)
  AND t.fecha_venta IN (/* la fecha_venta de la diaria, o las fechas_de_venta de la final */)
  AND t.id_ticket NOT IN (
    SELECT a.winning_carton_number
    FROM sorteo_audits a
    WHERE a.instancia_sorteo_id = 2
      AND a.id < 15  /* id de la auditoría que se comprueba */
      AND a.snapshot_data->>'lista_armada_en' = '2026-12-21T22:30:05-03:00'  /* su lista_armada_en */)
ORDER BY t.id_ticket;
```

Y desde los archivos originales, sin usar la base:

1. Para cada carga citada, `sha256sum` del archivo guardado (`storage/app/private/poceada/<sorteo>/<sha256>.txt`) debe ser igual al SHA-256 de la auditoría.
2. Se leen los archivos en el orden de carga con las reglas de la sección 5.3: se descartan las líneas anuladas, vacías o con error, y de cada número de ticket vale la primera aparición. De una carga con `fechas_descartadas` se quitan, después de leerla, los tickets de esas fechas, que dejan de contar para las cargas siguientes.
3. Se conservan los tickets de la fecha de venta de la diaria, o de las `fechas_de_venta` de la final, y se ordenan por número de ticket.
4. Se quitan los ganadores de los sorteos anteriores de la misma instancia con la misma `lista_armada_en`.

El comando `php artisan sorteo:verificar` hace estas comprobaciones sin modificar datos. Acepta el `id` de una auditoría, `--instancia=<id>` o `--sorteo=<id>`. En Estímulo Poceada comprueba los archivos de cada carga y que sus fechas descartadas en `import_logs` sean las de la auditoría, arma la lista desde los archivos y desde `tickets_poceada` y compara N, el SHA-256 y el ganador del índice. En padrón reconstruye la lista según el procedimiento anterior. Informa OK, DIFERENTE o NO VERIFICABLE por comprobación, con el motivo, y termina con código 1 si alguna da DIFERENTE.

## 10. Operaciones posteriores al sorteo

**Entrega.** Se registran fecha, nombre y documento de quien recibe, observaciones y una foto opcional, que se guarda en el almacenamiento privado y solo se ve con sesión iniciada. Hay una entrega por cartón y premio, aunque el cartón tenga varios titulares. En Estímulo Poceada cobra quien presenta el ticket: su nombre y su documento son obligatorios. El sistema emite un comprobante en PDF.

**Extracto de Estímulo Poceada.** Una instancia de Estímulo Poceada finalizada y con ganadores emite su extracto en PDF (`GET /instancias/{instancia}/extracto`, con sesión iniciada). El título es el nombre del sorteo, precedido de "EXTRACTO FINAL:" en el de la final; arriba va el día del sorteo. El de una diaria lista sus ganadores. El de la final lista los de todas las instancias del sorteo: cada diaria por fecha de venta y la final al cierre. El mismo extracto final se emite desde el sorteo (`GET /sorteo/{sorteo}/extracto-final`) cuando todas sus instancias finalizaron y alguna tiene ganadores, aunque no tenga final; arriba va el día de la última parte. Los ganadores se ordenan por zona de venta y, dentro de la zona, por la posición del premio y el orden del sorteo. Cada uno figura con su número de ticket, zona, agencia, subagencia, localidad del punto de venta (sección 5.3) y premio. Al final de la última página hay dos espacios de firma, con el nombre y el cargo cargados en el sorteo; sin cargo, ESCRIBANO/A a la izquierda y DIRECCIÓN DE QUINIELA a la derecha. El sorteo tiene un diseño de extracto, clásico o de Navidad, que solo cambia la presentación. El de Navidad agrega la hora programada del sorteo, la fecha y hora de venta de cada ticket (`tickets_poceada.vendido_en`) y, en cada diaria, el número de sorteo de la Quiniela Poceada: el de la mayoría de los tickets confirmados de su fecha de venta (`tickets_poceada.nro_sorteo`). El extracto solo lee datos ya registrados: no cambia nada.

**Edición.** El nombre y la fecha de una instancia se pueden corregir hasta que finaliza; en Estímulo Poceada también el tipo y la fecha de venta, lo que desactualiza las listas afectadas. Los premios ya sorteados no se pueden quitar, y los premios de una instancia con ganadores no se pueden reemplazar. Si al quitar un premio no queda ninguno pendiente en una instancia con ganadores, la instancia finaliza y queda registrado en `registro_acciones`.

**Cierre de una instancia.** Una instancia con al menos un ganador que ya no puede completar sus premios (por ejemplo, una diaria con menos tickets que premios) se finaliza a mano, con un motivo. Los premios sin sortear quedan sin ganador. Queda registrado en `registro_acciones` y, en Estímulo Poceada, se arman las listas que esperaban a esa instancia.

**Eliminación de una diaria.** Una diaria de Estímulo Poceada pendiente, sin ganadores ni auditoría, se puede eliminar, por ejemplo si se creó para un día sin ventas. Queda registrado en `registro_acciones` y la final se desactualiza.

**Reseteo de ganadores.** Es una acción excepcional, para un sorteo por vez. Exige escribir el nombre del sorteo y un motivo, y se rechaza si algún premio fue entregado o si hay un sorteo en curso. Borra a los ganadores, reabre las instancias y vacía sus listas: en padrón hay que volver a armarlas; en Estímulo Poceada se arman solas con todos los archivos confirmados. No borra `sorteo_audits`: marca cada registro como anulado y guarda en `registro_acciones` el usuario, el motivo, los ganadores borrados y las auditorías anuladas.

## 11. Acceso y seguridad

Son públicas la pantalla de ingreso, que es la dirección del sistema (`/`), la consulta del estado en vivo (`GET /api/pantalla`, sección 12) y la comprobación de funcionamiento (`GET /up`), que no devuelve datos. Lo demás exige sesión iniciada, también la pantalla del sorteo (sección 12). Con la sesión iniciada, la dirección del sistema lleva al panel. Los pedidos que modifican datos llevan protección CSRF.

| Control | Detalle |
|---|---|
| Alta de usuarios | No hay registro público. Las cuentas las crea el administrador en la sección Cuentas del panel. El equipo técnico conserva `php artisan operadores:crear` como respaldo; con la opción `--administrador` crea al administrador si todavía no hay uno |
| Recuperación de contraseña | No hay recuperación por correo. La restablece el administrador en la sección Cuentas o el equipo técnico con `php artisan operadores:restablecer`. Los dos generan una contraseña nueva, cierran las sesiones del usuario y, si se indica, quitan su segundo factor. La contraseña del administrador solo se restablece por consola |
| Contraseñas generadas | 24 caracteres entre letras y números, generados en el servidor al crear o restablecer una cuenta. Se muestran una sola vez: en el panel viajan solo en la respuesta del pedido, sin pasar por la sesión ni por el historial del navegador, y no se guardan en ningún registro. El usuario debe reemplazarla al ingresar: hasta hacerlo, las páginas del panel lo llevan al cambio de contraseña y los pedidos de datos se rechazan. La nueva debe ser distinta |
| Desactivación de usuarios | Las cuentas no se borran, para conservar quién realizó cada sorteo. El administrador las desactiva: no pueden ingresar y sus sesiones se cierran, a más tardar en su siguiente pedido. Se pueden reactivar. La cuenta del administrador no se puede desactivar |
| Contraseñas | Guardadas con bcrypt; 8 caracteres como mínimo. Cambiarla cierra las demás sesiones del usuario |
| Correo de la cuenta | Cambiarlo exige la contraseña actual |
| Intentos de ingreso | 5 por minuto por correo y dirección IP |
| Segundo factor | TOTP, optativo por usuario; 5 intentos por minuto |
| Sesión | 120 minutos de inactividad. No hay opción para mantenerla iniciada |
| Perfiles | Dos. Operador: realiza todas las operaciones de sorteo. Administrador: además gestiona las cuentas. Hay un solo administrador, `admin@lotcha.local`. La sección Cuentas y sus pedidos responden 403 a cualquier otro usuario |
| Encabezados | `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff` y `Referrer-Policy: strict-origin-when-cross-origin`. HSTS lo envía el servidor web |
| Proxies | Solo se aceptan los encabezados `X-Forwarded-*` de las direcciones indicadas en `TRUSTED_PROXIES` |
| Archivos | Los archivos de Estímulo Poceada y las fotos de entregas se guardan fuera del directorio público |

En producción corresponde `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE=true` y `LOG_LEVEL=warning`. Si el TLS termina en un equipo distinto del servidor de la aplicación, ese equipo va en `TRUSTED_PROXIES`. Las fotos de entregas registradas antes del 2 de diciembre de 2026 se pasan al almacenamiento privado con `php artisan entregas:mover-evidencias`; hasta hacerlo, el servidor web debe negar el acceso a `/storage/evidencia_entregas/`.

## 12. Pantallas en vivo

La pantalla del sorteo (`GET /pantalla/en-vivo`) es la que se transmite. Exige sesión iniciada y se abre desde el panel, en una pestaña nueva. No tiene botones: el sorteo se inicia desde el panel y la pantalla lo muestra. Puede haber varias abiertas, en distintas computadoras.

Cada pantalla consulta una vez por segundo `GET /api/pantalla`, sin usar la sesión. La respuesta contiene:

| Clave | Contenido |
|---|---|
| `sorteo` | `id`, `nombre` y `modalidad` del sorteo activo |
| `instancia` | `id` y `nombre` de la próxima instancia pendiente |
| `en_vivo` | El sorteo en curso: un identificador público derivado del turno (no el turno), la instancia que se sortea y su nombre, el tiempo transcurrido, los segundos de la cuenta regresiva y si se canceló |
| `en_vivo.ganador` | Cuando lo hay: cartón o número de ticket, premio, posición, cantidad de ganadores registrados, hora, modalidad y, en Estímulo Poceada, el punto de venta del ticket (zona, agencia y subagencia) y su localidad |
| `pantalla` | Diseño y sonido |

No incluye el turno, nombres ni documentos. El punto de venta y su localidad identifican a la agencia, no a una persona. Al abrirse, la pantalla recibe además la cantidad de cifras con que prepara la animación: en padrón, la del cartón más largo de la lista; en Estímulo Poceada, 18.

La pantalla es solo de presentación. Si está cerrada, sin conexión o atrasada, el sorteo se realiza igual y el resultado queda registrado.

### 12.1 Diseños

El diseño de la pantalla se elige en el panel: uno general y, en forma optativa, uno propio de cada sorteo, que tiene prioridad sobre el general. El diseño define la animación de la cuenta regresiva y del resultado, los colores y los efectos de sonido. No interviene en el sorteo.

| Regla | Detalle |
|---|---|
| Número mostrado | La animación muestra el cartón o ticket que devolvió el servidor, tal como figura en el origen. No muestra ningún número antes de recibirlo |
| Números largos | Los números de más de siete cifras que contienen solo cifras se muestran en grupos de tres. La separación es solo visual |
| Números que no se dibujan cifra por cifra | Las animaciones que dibujan cifra por cifra admiten de 1 a 18 cifras. Cualquier otro número, por ejemplo uno con letras, se muestra como texto completo, sin reemplazar ningún carácter |
| Cambio de diseño | Se aplica entre sorteos. Si llega durante un sorteo o con un ganador en pantalla, se aplica al comenzar el sorteo siguiente. Lo mismo vale cuando cambia la cantidad de cifras |
| Equipo sin WebGL 2 | Los diseños en tres dimensiones se reemplazan por su versión en dos dimensiones o, si no la tienen, por el diseño Clásico |
| Falla de un diseño | Si un diseño no se puede cargar, falla durante la animación o no muestra el resultado dentro de los 6 segundos de recibido, la pantalla usa el diseño Clásico. Lo mismo ocurre si el navegador pierde el acceso a la placa de video, en cualquier momento, también con el ganador en pantalla |

Cada cambio de los ajustes de la pantalla queda en el registro de la aplicación con el usuario y los valores anterior y nuevo. El cambio del diseño de un sorteo queda en el registro de modificaciones del sorteo.

La vista previa (`GET /pantalla/vista-previa/{diseño}`) exige sesión iniciada. Representa un sorteo de muestra con números generados en el navegador, que no provienen del origen. No pide turno, no consulta el estado en vivo, no registra nada y no afecta a las pantallas abiertas.

## 13. Fallas y recuperación

| Situación | Resultado |
|---|---|
| Error durante el sorteo | La transacción se deshace. No hay ganador ni registro y el turno se libera. Ante una falla de la base de datos el operador ve un mensaje fijo, sin detalles técnicos, y el detalle queda en el registro de la aplicación |
| Corte antes de confirmar la transacción | Igual que el caso anterior |
| Corte después de confirmarla | El sorteo es válido y está registrado; figura en la pantalla de la instancia |
| Quien inició el sorteo se desconecta en la cuenta regresiva | El sorteo no se realiza. El turno vence a los 10 segundos |
| Doble clic o pedido repetido | El turno ya usado se rechaza |
| Corte durante una importación del padrón | La importación queda sin completar y no se puede sortear |
| Archivo de Estímulo Poceada que falla al procesarse | La carga queda fallida, con el motivo, y sus tickets no participan. Se vuelven a armar las listas que la esperaban. El archivo se sube de nuevo |
| Lista de Estímulo Poceada que no se puede armar | El motivo queda en la instancia y el panel lo muestra. Se reintenta desde el panel |
| Instancia que no puede completar sus premios | Se cierra a mano (sección 10) |
| Cola detenida | En padrón, las importaciones y las listas automáticas esperan, y un sorteo con la lista armada no se ve afectado. En Estímulo Poceada los archivos quedan en proceso y las listas sin armar, y no se puede sortear. El panel avisa si la cola no avanza (un trabajo espera hace más de 3 minutos, ninguno está en proceso y en ese lapso no se tomó ni terminó ninguno) o si hubo trabajos fallidos en las últimas 24 horas. Las listas se pueden armar sin la cola con `php artisan poceada:preparar-listas <sorteo>` |

Los archivos de Estímulo Poceada son la evidencia de cada auditoría de esa modalidad: los respaldos deben incluir `storage/app/private` además de la base de datos. `php artisan poceada:depurar-archivos` borra los archivos de cargas descartadas o fallidas que ya no hacen falta para ninguna verificación; con `--dry-run` solo informa.

### 13.1 Actualización del sistema

1. Comprobar que no haya sorteos en curso ni archivos en proceso o sin confirmar.
2. Respaldar la base de datos (`pg_dump`) y `storage/app/private`.
3. Detener el proceso de la cola.
4. Publicar el código y ejecutar `composer install --no-dev -o` y `npm ci && npm run build`.
5. Ejecutar `php artisan migrate --force`, `php artisan optimize:clear` y `php artisan queue:restart`. Con las variables del servicio de agencias cargadas en el entorno (`REST_CLIENT`, `WS_CLIENT_ID`, `WS_USERNAME` y `WS_PASSWORD`), ejecutar `php artisan agencias:sincronizar`: la primera vez completa la localidad de todos los tickets ya cargados, lo que con más de un millón de tickets lleva alrededor de un minuto.
6. Iniciar la cola bajo un supervisor con reinicio automático: un solo proceso `php artisan queue:work --timeout=600`, con un tiempo de detención mayor que 600 segundos y `DB_QUEUE_RETRY_AFTER=660`. En el servidor el proceso corre con el JIT de PHP (`php -d opcache.enable_cli=1 -d opcache.jit=tracing -d opcache.jit_buffer_size=64M artisan queue:work ...`), que acelera la lectura de los archivos de Estímulo Poceada. Es optativo: no cambia ningún resultado.
7. Anotar el commit publicado y comprobar los SHA-256 de la sección 2.

Las migraciones no se revierten en producción: las de Estímulo Poceada se niegan a revertirse si hay datos de esa modalidad. Ante un problema se restaura el respaldo.

## 14. Ensayos

Ensayos internos. No reemplazan a los de un laboratorio.

Las secciones 14.1 a 14.3 corresponden al 2 de diciembre de 2026, sobre el commit `fc18e43`, anterior a la modalidad Estímulo Poceada. Desde entonces cambiaron `ExecuteSorteoAction` y otros archivos de la sección 2, pero no el generador ni la línea que lo usa (sección 6).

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

### 14.4 Pruebas automáticas y Estímulo Poceada

Del 16 de diciembre de 2026, sobre la versión de la sección 2, en macOS con PHP 8.5.13 y PostgreSQL 18.1.

La suite automática tiene 931 pruebas. Pasan todas en PostgreSQL; en SQLite pasan todas salvo una, que requiere PostgreSQL y se omite. La carga de un archivo de 180 MB se omite donde PHP no acepta ese tamaño. Otras 9 corren aparte y solo en PostgreSQL: 6 de concurrencia, 2 de migraciones y la medición de volumen. La integración continua ejecuta la suite con cada cambio, en SQLite y en PostgreSQL 18, junto con las de concurrencia y migraciones. Entre ellas:

| Prueba | Qué comprueba |
|---|---|
| Generador sustituido por uno que devuelve el máximo del rango | En padrón y en las dos instancias de Estímulo Poceada: una sola consulta al generador por sorteo, con el rango 0 a N - 1; el índice registrado es el devuelto, el SHA-256 corresponde a la lista y el ganador es el último de la lista por `id` |
| Lectura independiente de los archivos | Dos archivos con anulados, reimpresos, errores de seis tipos, repetidos dentro de un archivo y entre archivos y una fecha sin diaria. Dos diarias y la final, con dos premios cada una: las seis auditorías coinciden con la lista recalculada desde los archivos guardados |
| Confirmación que descarta los tickets de una diaria ya sorteada | Las auditorías de la diaria siguiente y de la final coinciden con la lista recalculada desde los archivos guardados; un ticket descartado que llega en un archivo posterior se incorpora. `sorteo:verificar` da OK, y DIFERENTE si cambian las fechas descartadas en `import_logs` |
| 8 sorteos simultáneos sobre una instancia con 5 premios | 5 ganadores, sin repetir |
| 6 instancias del mismo sorteo, sorteadas a la vez, que compiten por 2 cartones | Ningún cartón gana dos veces |
| 6 pedidos de turno y 6 de sorteo simultáneos | Se otorga un turno y se realiza un sorteo |
| Sorteos simultáneos con la confirmación o el descarte de un archivo | Sin bloqueos mutuos ni errores de la base; estado final coherente |
| Migración sobre datos con el esquema anterior | Los datos existentes no cambian y se siguen leyendo |
| Pedidos de un operador común a cada acción de la sección Cuentas | Responden 403 y no cambian ninguna cuenta ni el registro de acciones |
| Cuenta desactivada con sesión abierta o con contraseña correcta | No ingresa, tampoco antes del segundo factor, y su sesión se cierra en el siguiente pedido |
| Cuenta con contraseña generada | Las páginas del panel la llevan al cambio de contraseña y el pedido de turno se rechaza hasta que la cambie |

Medición de la final de Estímulo Poceada con 1.200.000 tickets de 5 fechas de venta, en 3 corridas:

| Etapa | Duración |
|---|---|
| Armado de la lista | 14,9 a 16,9 s |
| Sorteo | 1,9 a 2,1 s |

## 15. Limitaciones conocidas

- Hay dos perfiles, operador y administrador de cuentas. No se separan las funciones de carga, sorteo y entrega.
- El segundo factor es optativo.
- La activación de sorteos, la preparación manual de una lista y el agregado o quite de un premio en una sola instancia no registran al usuario que los hizo, salvo el quite que finaliza una instancia.
- `sorteo_audits` y `registro_acciones` son tablas comunes: el sistema no ofrece ninguna función para modificarlas, pero quien administre la base de datos puede hacerlo. La integridad depende del control de acceso al servidor y de sus copias de respaldo.
- En padrón la auditoría guarda el SHA-256 de la lista y no la lista completa, y el archivo CSV no se conserva. Para una comprobación posterior se recomienda exportar la lista (sección 9.2). En Estímulo Poceada la lista se recalcula desde los archivos guardados mientras se conserven.
- La restricción que exige un titular o un ticket por ganador existe en PostgreSQL. Las pruebas automáticas en SQLite no la tienen.
- En Estímulo Poceada la cola de trabajos es necesaria para sortear (sección 13).
- El registro de la aplicación es un archivo de texto, sin rotación ni firma en la configuración predeterminada.
- El sistema toma el padrón y los tickets tal como los recibe: no comprueba que los cartones o tickets hayan sido vendidos ni la identidad de los titulares. Un ticket se considera anulado solo si llega con estado `A`.
