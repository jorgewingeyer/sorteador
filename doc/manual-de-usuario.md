# Sorteador: manual de usuario

Lotería Chaqueña. Diciembre de 2026.

Este manual explica cómo preparar un sorteo, realizarlo en vivo y registrar la entrega de los premios. Está dirigido a las personas que operan el sistema; no hace falta conocimiento técnico.

## Contenido

1. [Conceptos](#1-conceptos)
2. [Ingreso al sistema](#2-ingreso-al-sistema)
3. [La lista de sorteos](#3-la-lista-de-sorteos)
4. [Crear un sorteo](#4-crear-un-sorteo)
5. [La página del sorteo](#5-la-página-del-sorteo)
6. [Cargar el padrón](#6-cargar-el-padrón)
7. [Estímulo Poceada: cargar los tickets](#7-estímulo-poceada-cargar-los-tickets)
8. [Cargar los premios](#8-cargar-los-premios)
9. [Activar el sorteo](#9-activar-el-sorteo)
10. [Preparar la pantalla del sorteo](#10-preparar-la-pantalla-del-sorteo)
11. [Realizar el sorteo](#11-realizar-el-sorteo)
12. [Entregar los premios](#12-entregar-los-premios)
13. [Otras tareas](#13-otras-tareas)
14. [Mensajes y qué hacer](#14-mensajes-y-qué-hacer)

## 1. Conceptos

Un **sorteo** es el evento completo, por ejemplo "Sorteo Aniversario". Se compone de una o más **instancias**, que son las fechas en que se sortea. De cada instancia sale una **lista**: los participantes de esa fecha.

Cada sorteo tiene una **modalidad**, que define quiénes participan:

- **Padrón CSV.** El padrón es el archivo con las personas inscriptas y sus números de cartón. Lo que se sortea es el número de cartón. Cada cartón figura una sola vez en la lista, aunque pertenezca a más de una persona. Si sale un cartón compartido, todos sus titulares figuran como ganadores de un único premio, que se entrega una sola vez. Un cartón gana una sola vez por sorteo: el que gana en una instancia queda afuera de las demás.
- **Estímulo Poceada.** Los participantes son los tickets de apuesta vendidos, que llegan en un archivo de texto por día. Lo que se sortea es el número de ticket. Las instancias son **diarias**, una por fecha de venta, y una **final**. En cada diaria juegan los tickets vendidos ese día; en la final, los de todos los días con diaria, también los que ya ganaron una diaria. Un ticket gana como máximo un premio en cada instancia.

## 2. Ingreso al sistema

Abrir la dirección del sistema e ingresar el correo y la contraseña. Si la cuenta tiene activada la verificación en dos pasos, el sistema pide además el código de la aplicación del teléfono.

![Pantalla de ingreso](imagenes/01-ingreso.png)

Las cuentas las crea el administrador del sistema; no hay registro abierto. Quien olvidó su contraseña debe pedirle al administrador que la restablezca.

La contraseña de una cuenta nueva o restablecida la genera el sistema. Al ingresar con ella, el sistema pide cambiarla antes de continuar: escribir la contraseña recibida y dos veces la nueva, que debe tener al menos 8 caracteres y ser distinta de la recibida. Hasta cambiarla no se puede usar el panel; **Cerrar sesión** sigue disponible.

Una cuenta desactivada no puede ingresar. Si la cuenta se desactiva con la sesión abierta, la sesión se cierra en la siguiente acción.

Cada persona debe usar su propia cuenta: el sistema registra quién realizó cada sorteo. La sesión se cierra sola después de dos horas sin uso.

## 3. La lista de sorteos

Es la primera pantalla después de ingresar. Cada renglón muestra el sorteo, lo que le falta para poder sortearse y su próxima fecha.

![Lista de sorteos](imagenes/02-lista-de-sorteos.png)

El botón **Continuar** o **Abrir** lleva a la página del sorteo. **Ocultar** saca de la lista los sorteos viejos sin borrar nada; se vuelven a ver con **Ver ocultos**. El sorteo activo no se puede ocultar.

## 4. Crear un sorteo

1. Presionar **Nuevo sorteo**.
2. Escribir el nombre. Es el que se ve en la pantalla del sorteo durante la transmisión.
3. Elegir la **Modalidad**: **Padrón CSV** o **Estímulo Poceada**.
4. Completar el nombre y la fecha de cada instancia. **Agregar otra** propone el día siguiente a la misma hora. Para quitar una, usar la cruz. En Estímulo Poceada, indicar también si es una diaria o la final y, en cada diaria, su fecha de venta.
5. Si el sorteo lleva un diseño propio para la pantalla, elegirlo en **Diseño de la pantalla**. Si no, dejar **Usar el general** (ver [Diseño y sonido](#diseño-y-sonido)).
6. Presionar **Crear y continuar**.

![Nuevo sorteo](imagenes/03-nuevo-sorteo.png)

Se abre la página del sorteo. Después se pueden agregar más instancias y corregir nombres y fechas.

## 5. La página del sorteo

Reúne todo lo necesario: padrón o archivos de tickets, premios e instancias. El recuadro superior indica qué falta. Cuando dice **Todo listo**, se puede sortear.

![Página del sorteo](imagenes/04-pagina-del-sorteo.png)

Cada instancia muestra su estado. Los más frecuentes son:

| Estado | Significado |
|---|---|
| Falta el padrón | Todavía no se cargó ningún archivo |
| Cargando el padrón | La importación está en curso |
| Procesando el archivo | Estímulo Poceada: el archivo de tickets se está procesando |
| Hay un archivo por confirmar | Estímulo Poceada: hay que revisar el archivo y confirmarlo o descartarlo |
| Faltan los tickets | Estímulo Poceada: no hay tickets confirmados de la fecha de venta de la diaria |
| Faltan premios | La instancia no tiene premios asignados |
| Falta preparar la lista | Hay participantes, pero la lista no está armada. En padrón, presionar **Preparar lista**. En Estímulo Poceada se prepara sola |
| Preparando la lista | Estímulo Poceada: la lista se está armando. La página se actualiza sola |
| Empezó con el padrón anterior | Ya tiene ganadores y después se cargó otro padrón |
| Se sortea después de las diarias | Estímulo Poceada: la final espera a que terminen todas las diarias |
| Lista, falta activar el sorteo | Está completa, pero el sorteo está inactivo |
| Preparada | Está completa; se sortea en la fecha indicada |
| Lista para sortear | Se puede sortear ahora |
| Sin participantes: falta cerrarla | No quedan participantes para los premios que faltan. Ver [Cerrar una instancia](#cerrar-una-instancia) |
| Finalizada | Se sortearon todos sus premios o se cerró |

**Editar**, en cada instancia, permite corregir el nombre y la fecha hasta que finaliza; en Estímulo Poceada, también el tipo y la fecha de venta. **Agregar instancia** suma una fecha nueva.

Si los archivos o las listas no avanzan, la página muestra un aviso: el proceso que los ejecuta puede estar detenido. En ese caso, avisar al equipo técnico.

## 6. Cargar el padrón

Solo en sorteos de modalidad **Padrón CSV**.

El padrón es un archivo CSV con una fila de encabezados. Las columnas pueden estar en cualquier orden.

| Dato | Encabezados aceptados | Obligatorio |
|---|---|---|
| Documento | `DNI` | Sí |
| Nombre | `Nombre` y `Apellido`, o `full_name` | Sí |
| Número de cartón | `Nro. Cartón`, `Cartón` o `carton_number` | Sí |
| Teléfono | `Tel.`, `Telefono` o `phone` | No |
| Localidad | `Localidad` o `location` | No |
| Provincia | `Provincia` o `province` | No |

Las columnas pueden separarse con coma o con punto y coma. El tamaño máximo figura en la zona de carga.

1. En la página del sorteo, arrastrar el archivo al recuadro de **Padrón** o hacer clic para elegirlo.
2. Verificar el nombre del archivo y presionar **Importar Inscriptos**.
3. Esperar. La página muestra el avance y se actualiza sola.

Al terminar, el sistema prepara la lista de todas las instancias que todavía no tienen ganadores. Mientras el archivo se carga no se puede sortear.

Si se carga un padrón nuevo, reemplaza al anterior: participan solo los cartones del último archivo. Por eso conviene que cada archivo traiga el padrón completo.

Una instancia que ya tiene ganadores no cambia sola. Si corresponde usar el padrón nuevo, abrirla y presionar **Limpiar y Cargar Participantes**.

Para ver las filas descartadas y el motivo, usar **Ver inscriptos e historial**.

## 7. Estímulo Poceada: cargar los tickets

Solo en sorteos de modalidad **Estímulo Poceada**. Los archivos se cargan en la sección **Archivos de la Poceada** de la página del sorteo.

### Subir y confirmar el archivo del día

1. Elegir el archivo de texto y presionar **Subir archivo**. El sistema lo comprime antes de enviarlo (el botón muestra **Comprimiendo...** y después **Subiendo...**). No cerrar la página ni usar otra acción hasta que termine la subida.
2. Esperar mientras se procesa. La página se actualiza sola.
3. Revisar el desglose: cantidad de tickets, anulados, reimpresos, líneas con error y repetidos, y, para cada fecha de venta, dónde juegan sus tickets.
4. Presionar **Confirmar**, revisar el resumen y presionar **Confirmar archivo**. Si el archivo trae tickets de una diaria ya sorteada, antes hay que elegir qué hacer con ellos (ver más abajo). Si algo no corresponde, presionar **Descartar** y subir el archivo correcto.

Los tickets participan solo después de confirmar el archivo. Al confirmarlo, el sistema prepara solo las listas de las instancias afectadas.

Mientras hay un archivo procesándose o sin confirmar no se puede subir otro ni sortear. El mismo archivo no se puede subir dos veces.

### Localidad de cada ticket

El archivo no trae la localidad del punto de venta: el sistema la toma del catálogo de agencias de la Lotería, por agencia y subagencia. Al subir cada archivo el catálogo se actualiza solo. Debajo de la zona de carga figuran la cantidad de agencias y subagencias del catálogo y cuándo se actualizó por última vez.

Si algún punto de venta del archivo no figura en el catálogo, el desglose lo avisa: cuántos tickets quedaron sin localidad y de qué agencias y subagencias. En ese caso presionar **Actualizar agencias**. Si siguen sin figurar, los tickets participan igual, sin localidad. La localidad no cambia en qué sorteos participa un ticket ni quién gana: solo se muestra en el listado de tickets, en los ganadores, en la pantalla del sorteo y en el extracto.

### Dónde juega cada ticket

Un archivo puede traer ventas de varias fechas. Para cada fecha, el desglose indica:

| Aviso | Qué significa |
|---|---|
| Juega en *nombre de la diaria* | La diaria todavía no se sorteó: los tickets juegan en ella y en la final |
| La diaria de este día ya se sorteó | Los tickets llegaron después del sorteo de su diaria. Al confirmar se elige si juegan solo en la final o se descartan |
| Descartados al confirmar | Archivo ya confirmado: los tickets de ese día se descartaron porque su diaria ya se había sorteado. No participan en ningún sorteo |
| Día adicional de la final | Los tickets juegan solo en la final |
| No hay diaria para este día | Es un día de la promoción sin diaria: los tickets no participan en ningún sorteo. Si falta crear esa diaria, crearla antes de confirmar |
| Fuera de las fechas de la promoción | Son ventas anteriores a la primera diaria o posteriores a la última: no participan, como corresponde |

### Tickets de una diaria ya sorteada

Si el archivo trae tickets vendidos un día cuya diaria ya se sorteó, por ejemplo tickets del lunes que llegan en el archivo del martes, esos tickets ya no pueden jugar su diaria. Al confirmar, el sistema muestra cuántos son y pide elegir una opción:

- **Sumarlos a la final**: juegan solo en la final.
- **Descartarlos**: no participan en ningún sorteo. El resto del archivo se confirma igual.

**Confirmar archivo** se habilita después de elegir. Si un archivo posterior vuelve a traer un ticket descartado, ese ticket se incorpora como cualquier otro.

Una vez confirmado, el desglose del archivo muestra cuántos tickets se descartaron. **Ver los tickets descartados** detalla los primeros 100, con su línea del archivo y su fecha de venta; si hay más, un enlace lleva al listado completo.

Si mientras el diálogo estaba abierto se sorteó una diaria, el sistema rechaza la confirmación y muestra el desglose actualizado para revisarlo y volver a elegir.

### La final

La final se sortea después de todas las diarias, con los tickets de todos los días con diaria. Su lista se prepara sola cuando termina la última diaria.

En forma optativa, la final puede tener un **día adicional**: una fecha de venta cuyos tickets juegan solo en la final, por ejemplo las ventas del mismo día de la final. Se indica con **Editar** en la instancia final, en **Día adicional (optativo)**. Si no hace falta, se deja vacío.

Una vez sorteada la final no se pueden sumar más tickets.

### Consultar los tickets

**Ver los tickets**, en la sección **Archivos de la Poceada**, y **Ver sus tickets**, en cada archivo, llevan al listado de tickets del sorteo en **Participantes**. Se ordenan por número y muestran fecha y hora de venta, dónde juega cada uno, punto de venta y su localidad, importe y cantidad de apuestas, archivo y línea, y en qué instancia ganó.

El primer filtro elige qué tickets ver:

| Opción | Qué muestra |
|---|---|
| Incorporados | Los tickets de los archivos confirmados |
| De archivos por confirmar | Los tickets de un archivo que todavía no se confirmó |
| Descartados al confirmar | Los tickets de diarias ya sorteadas que se descartaron al confirmar su archivo. No participan en ningún sorteo |

También se puede filtrar por archivo y por fecha de venta, y buscar un número de ticket. No hace falta escribir los ceros iniciales.

La columna **Dónde juega** indica:

| Indicación | Significado |
|---|---|
| *Nombre de la diaria* y la final | El ticket juega su diaria y la final |
| Solo la final: llegó después del sorteo de su diaria | Su archivo se confirmó cuando la diaria ya se había sorteado, y se eligió sumarlo a la final |
| Solo la final: día adicional de la final | Es del día adicional de la final |
| En ningún sorteo | Su fecha de venta no tiene diaria, o está fuera de las fechas de la promoción |
| Se elige al confirmar | Archivo por confirmar con tickets de una diaria ya sorteada (ver más arriba) |

En los tickets de un archivo por confirmar, la columna se llama **Dónde jugará**: indica dónde jugarán al confirmarlo.

### Descartar un archivo

Un archivo por confirmar se puede descartar siempre. Uno ya confirmado se puede descartar solo si todavía no intervino en ningún sorteo, ninguno de sus tickets ganó y ningún otro archivo depende de él. Si no se puede, el sistema indica el motivo debajo del botón.

### Eliminar una diaria

Una diaria creada por error, por ejemplo para un día sin ventas, se puede eliminar mientras no tenga ganadores, con **Eliminar** en su renglón de la página del sorteo. Queda registrado quién lo hizo.

## 8. Cargar los premios

1. En la página del sorteo, presionar **Agregar premios** o **Editar premios**.
2. En **Aplicar a**, marcar las instancias que tendrán esos premios.
3. Escribir el nombre del premio. Si ya existe en el catálogo, elegirlo; si no, presionar **Crear**.
4. Indicar la cantidad. Las flechas cambian el orden.
5. Presionar **Guardar**.

![Premios](imagenes/05-premios.png)

El orden define el puesto. Se sortea del último puesto al primero, de modo que el premio mayor queda para el final.

Las instancias que ya tienen ganadores no se pueden elegir. Para agregar o quitar premios en una instancia empezada, usar la sección **Premios** de su propia pantalla; los que ya se empezaron a sortear no se pueden quitar.

## 9. Activar el sorteo

Solo puede haber un sorteo activo a la vez. El activo es el que se muestra en la pantalla del sorteo y el único que se puede sortear.

El primer sorteo que se crea queda activo. Para cambiarlo, abrir la página del otro sorteo y presionar **Activar sorteo**: el anterior se desactiva. La página indica cuál es el activo en ese momento.

## 10. Preparar la pantalla del sorteo

La pantalla del sorteo es la que se transmite por la televisión o el proyector. Muestra el sorteo activo, la cuenta regresiva y el número ganador, sin ningún botón.

![Pantalla del sorteo](imagenes/07-pantalla-principal.jpg)

1. En la computadora que se transmite, ingresar al sistema y presionar **Pantalla del sorteo**, al pie del menú. La pantalla se abre en una pestaña nueva.
2. Llevar esa pestaña a la televisión o al proyector.
3. Hacer un clic en cualquier lugar de la pantalla. Los navegadores no reproducen sonido hasta que hay una interacción.
4. Dejar la pestaña abierta y a la vista. Sigue al sorteo activo sin necesidad de recargarla.

El sorteo se realiza desde el panel, en otra pestaña de la misma computadora o en otra computadora (ver [Realizar el sorteo](#11-realizar-el-sorteo)).

La pantalla exige la sesión iniciada. Si se abre su dirección sin sesión, el sistema pide ingresar y después la muestra. Si la sesión de la computadora que transmite se cierra por falta de uso, la pantalla sigue mostrando los sorteos, pero al pasar a otra instancia o a otro sorteo muestra la pantalla de ingreso. Usar el panel en esa misma computadora mantiene la sesión abierta.

### Diseño y sonido

La pantalla del sorteo puede mostrarse con distintos diseños según la ocasión. El diseño cambia la animación de la cuenta regresiva y del número ganador, los colores y el sonido. No cambia el sorteo.

En el menú, **Pantalla** reúne los ajustes:

- **Diseño general**: el que se usa cuando el sorteo activo no tiene uno propio. **Clásico** es el diseño habitual.
- **Sonido de la pantalla**: activa o silencia el sonido en todas las pantallas y en todos los diseños. Conviene silenciarlo cuando la transmisión lleva su propio audio.
- **Ahora en pantalla**: indica qué sorteo y qué diseño se están mostrando, y si el diseño es el del sorteo o el general.
- **Vista previa**: abre el diseño en una pestaña nueva con un sorteo de muestra. La barra inferior permite probar números de 5 y de 18 cifras, uno con letras, un sorteo que no se realiza y el sonido. No afecta a la pantalla que está al aire ni realiza ningún sorteo. Conviene usarla para ensayar el diseño en la computadora que se transmite.

Los cambios se aplican al presionar **Guardar**.

Un sorteo puede tener su propio diseño: se elige en **Diseño de la pantalla** al crearlo, o después con **Editar nombre** en su página. La opción **Usar el general** deja el de la página **Pantalla**.

Las pantallas abiertas cambian solas, sin recargarlas, en uno o dos segundos. Si el cambio llega durante un sorteo o con un ganador en pantalla, se aplica al comenzar el sorteo siguiente.

Los diseños disponibles son **Clásico**, **Urna de sorteo**, **Bolillero clásico**, **Máquina de aire**, los tres de Navidad (**Regalo sorpresa**, **Esferas del árbol** y **Árbol de luces**) y **Año Nuevo · Reloj y fuegos artificiales**. Todos, salvo el Clásico y Esferas del árbol, usan animaciones en tres dimensiones. Si la computadora no puede mostrarlas, los diseños de Navidad usan una versión más simple y los demás muestran el Clásico. Si un diseño no carga, también muestra el Clásico. En todos los casos el número ganador aparece igual.

El navegador reproduce sonido recién después de un clic en la página. Vale también para la vista previa.

## 11. Realizar el sorteo

1. En la página del sorteo, presionar **Ir a sortear** en la instancia que corresponde.
2. Verificar el premio que figura en **Se sortea ahora**.
3. Presionar **Ejecutar Sorteo** y confirmar.

![Instancia lista para sortear](imagenes/06-instancia.png)

En la pantalla del sorteo comienza la cuenta regresiva. Al terminar se realiza el sorteo y aparece el número ganador: el cartón o, en Estímulo Poceada, el ticket con la localidad y el punto de venta. En el panel, el ganador se agrega a la lista sin recargar la página.

![Cartón ganador en la pantalla del sorteo](imagenes/08-pantalla-ganador.jpg)

Los números de más de siete cifras se muestran en grupos de tres para facilitar la lectura. La separación no forma parte del número.

Mientras dura el sorteo, desde la cuenta regresiva hasta que se muestra el resultado, el botón queda bloqueado en todas las computadoras para que no se superpongan dos sorteos. En ese lapso el sistema tampoco acepta cambios en ese sorteo, como subir o confirmar archivos, modificar instancias o premios, o resetear ganadores: responde que hay un sorteo en curso. Cuando el botón vuelve a habilitarse se puede sortear el premio siguiente.

El número ganador queda en la pantalla del sorteo hasta el próximo sorteo.

Cuando se sortearon todos los premios, la instancia finaliza y la pantalla del sorteo pasa a la siguiente.

Una instancia se puede sortear desde el día programado, a cualquier hora. No se puede sortear antes.

Si el panel muestra un error después de presionar **Ejecutar Sorteo**, revisar la lista de ganadores de la instancia: se actualiza sola e indica si el sorteo llegó a realizarse.

## 12. Entregar los premios

Los ganadores figuran en la pantalla de la instancia, el más reciente primero.

Debajo de cada ganador se muestran los datos de su sorteo:

- **Posición sorteada**: el lugar que salió, contado desde 1, y cuántos participantes había en la lista. Si la instancia tiene varios premios, se cuenta sobre los que quedaban en ese momento.
- **Id en la lista** y **Rango de la lista** (Estímulo Poceada): el número interno del ticket en la lista del sorteo, y el primero y el último de esa lista. En el primer premio de la instancia, la posición es el id menos el comienzo del rango, más uno.
- **Línea en el archivo** (Estímulo Poceada): el renglón del ticket en el archivo de ventas, con el nombre del archivo y la fecha en que se cargó. No coincide con la posición, porque la lista se ordena por número de ticket y solo incluye los del sorteo.

![Ganadores de la instancia](imagenes/10-ganadores.png)

1. Presionar **Entregar** en el renglón del ganador.
2. Verificar el nombre y el documento de quien retira. En padrón, el sistema propone los del ganador. En Estímulo Poceada cobra quien presenta el ticket: comprobar que el número del ticket coincida e ingresar su nombre y su documento, que son obligatorios.
3. Si corresponde, adjuntar una foto y agregar observaciones.
4. Presionar **Registrar Entrega**.

![Registro de entrega](imagenes/09-entrega.png)

El estado pasa a **Entregado**. Con **Ver** se consultan los datos, la foto y el comprobante, que se descarga en PDF.

La entrega no se puede deshacer desde el sistema. Si el cartón es compartido y se entregó a un titular, los demás figuran como **Entregado a otro titular**.

## 13. Otras tareas

### Consultar inscriptos

En **Participantes** se elige un sorteo de padrón y se ven el historial de importaciones y el listado de inscriptos. Se puede buscar por nombre, documento o cartón y filtrar por ganadores. En un sorteo Estímulo Poceada, la misma página lista sus tickets (sección 7).

![Participantes](imagenes/11-participantes.png)

### Catálogo de premios

En **Premios** se ven todos los premios y en qué sorteos se usan. **Nuevo premio** agrega uno al catálogo.

### Corregir un sorteo

En la página del sorteo, **Editar nombre** permite cambiar el nombre, la descripción y el diseño de la pantalla. En Estímulo Poceada también se eligen ahí el diseño del extracto de ganadores y el nombre y el cargo de las dos personas que lo firman.

### Extracto de ganadores (Estímulo Poceada)

Cuando una instancia de Estímulo Poceada finaliza con ganadores, se puede descargar su extracto en PDF con **Extracto**, en la pantalla de la instancia o en su renglón de la página del sorteo.

- El extracto de una diaria lista sus ganadores ordenados por zona: número de ticket, zona, agencia, subagencia, localidad y premio. El título es el nombre del sorteo; arriba figura el día del sorteo.
- El extracto final reúne a los ganadores de todo el sorteo: cada diaria por fecha de venta y, al cierre, la final. Su título es "EXTRACTO FINAL:" seguido del nombre del sorteo. Se descarga con **Extracto final**, en el renglón de la final ya sorteada o, cuando todas las instancias finalizaron, en el aviso de la página del sorteo. Desde ese aviso también se obtiene en un sorteo sin final.

El diseño se elige en el sorteo, con **Editar nombre**, y se puede cambiar en cualquier momento: el extracto se genera con el diseño elegido al descargarlo.

| Diseño | Qué muestra |
|---|---|
| Clásico | Los datos anteriores |
| Navidad | Los mismos datos con un fondo navideño y, además, la hora programada del sorteo, la fecha y hora de venta de cada ticket y el número de sorteo de la Quiniela Poceada de cada diaria, que sale del archivo de tickets |

Al final de la última página hay dos espacios de firma, con el nombre y el cargo cargados en el sorteo. Si no se cargó el cargo, se imprimen **Escribano/a**, a la izquierda, y **Dirección de Quiniela**, a la derecha.

### Cerrar una instancia

Si a una instancia ya empezada no le quedan participantes para los premios que faltan, por ejemplo una diaria con menos tickets que premios, no puede finalizar sola. En ese caso su estado es **Sin participantes: falta cerrarla**. En la pantalla de la instancia, presionar **Cerrar instancia**, escribir el motivo y confirmar. Los premios que faltaban quedan sin ganador y queda registrado quién la cerró. En Estímulo Poceada, cerrar la última diaria habilita la final.

### Resetear ganadores

Borra a los ganadores de un sorteo para volver a sortearlo. Es una acción excepcional, por ejemplo ante un sorteo realizado por error. Se encuentra en **Participantes**.

1. Presionar **Resetear Ganadores** y elegir el sorteo.
2. Escribir el nombre del sorteo, tal como figura, para confirmar.
3. Escribir el motivo.
4. Presionar **Resetear ganadores**.

Es irreversible: las instancias vuelven a quedar pendientes. En padrón hay que preparar sus listas otra vez; en Estímulo Poceada se preparan solas. El sistema lo rechaza si algún premio ya fue entregado o si hay un sorteo en curso. Queda registrado quién lo hizo, el motivo y los ganadores borrados, y los sorteos anteriores quedan marcados como anulados.

### Cuenta y contraseña

En el menú del usuario, abajo a la izquierda, **Ajustes** permite cambiar el nombre, el correo, la contraseña y el tema, y activar la verificación en dos pasos. Para cambiar el correo se pide la contraseña actual. Al cambiar la contraseña se cierran las sesiones abiertas en otras computadoras.

### Cuentas (administrador)

La sección **Cuentas** del menú solo la ve el administrador del sistema, `admin@lotcha.local`. El administrador también puede realizar todas las tareas de los sorteos. La sección lista cada cuenta con su estado, si tiene pendiente el cambio de contraseña y si usa la verificación en dos pasos.

- **Nueva cuenta.** Escribir nombre y apellido y el correo, y presionar **Crear cuenta**. El sistema genera la contraseña y la muestra una sola vez, con un botón para copiarla. Entregarla a la persona por un medio seguro: al cerrar la ventana no se puede volver a ver.
- **Restablecer contraseña.** Para quien la olvidó. Genera una contraseña nueva, que se muestra una sola vez como en el alta, y cierra las sesiones abiertas de esa cuenta. Si la persona perdió el teléfono de la verificación en dos pasos y sus códigos de recuperación, marcar **Quitar también la verificación en dos pasos**.
- **Desactivar.** La persona no puede volver a ingresar y se cierran sus sesiones. Las cuentas no se borran: los sorteos, las entregas y los registros siguen mostrando quién hizo cada cosa.
- **Reactivar.** Devuelve el acceso a una cuenta desactivada, con la contraseña que tenía. Para restablecer la contraseña de una cuenta desactivada, primero hay que reactivarla.

Después de un alta o un restablecimiento, la persona tiene que cambiar la contraseña al ingresar. Cada alta, restablecimiento, desactivación y reactivación queda registrada con quién la hizo.

La cuenta del administrador no se puede desactivar ni restablecer desde esta sección: su contraseña se cambia en **Ajustes**. Si la olvida, la restablece el equipo técnico.

## 14. Mensajes y qué hacer

| Mensaje | Qué hacer |
|---|---|
| El correo o la contraseña no son correctos. | Verificar los datos. Después de varios intentos hay que esperar un minuto |
| La cuenta está desactivada. Consulta con el administrador. | Pedir al administrador que la reactive |
| Antes de continuar tienes que cambiar tu contraseña. | Cambiar la contraseña en la página que muestra el sistema |
| La nueva contraseña tiene que ser distinta de la actual. | Elegir una contraseña propia, distinta de la recibida |
| Ya existe una cuenta con ese correo. | La persona ya tiene cuenta. Si está desactivada, reactivarla |
| El sorteo no está activo. | Activarlo desde su página |
| La instancia está programada para el... | Esperar a esa fecha o corregirla con **Editar** |
| No hay participantes habilitados para este sorteo. | En padrón, presionar **Limpiar y Cargar Participantes** y verificar que haya un padrón cargado. En Estímulo Poceada, verificar que el archivo de esa fecha esté confirmado. Si la instancia ya tiene ganadores, cerrarla |
| La lista de participantes se armó con un padrón anterior. | Presionar **Limpiar y Cargar Participantes** |
| La última importación todavía se está procesando. | Esperar a que termine |
| La última importación quedó incompleta. | Volver a importar el archivo completo |
| Hay un archivo de la Poceada en proceso o sin confirmar. | Esperar a que termine de procesarse y confirmarlo o descartarlo |
| Cambió qué diarias de las fechas del archivo ya se sortearon... | Revisar el desglose actualizado, volver a elegir qué hacer con los tickets de diarias ya sorteadas y confirmar |
| Elige qué hacer con los tickets de diarias ya sorteadas... | Elegir **Sumarlos a la final** o **Descartarlos** antes de confirmar |
| La lista de la instancia está desactualizada: prepárala de nuevo. | Esperar a que la lista se prepare sola; si muestra un error, presionar **Preparar lista** |
| La final ya tiene ganadores: no se pueden sumar tickets. | No corresponde cargar más archivos en ese sorteo |
| No hay más premios configurados para sortear. | Agregar premios a la instancia |
| Hay un sorteo en curso. Espere a que se muestre el resultado. | Esperar a que el botón se habilite |
| Hay un sorteo en curso: espera a que se muestre el resultado y vuelve a intentarlo. | La acción se rechazó porque se está sorteando. Repetirla después del resultado |
| El turno venció o ya se usó. | Presionar **Ejecutar Sorteo** otra vez |
| Esta instancia de sorteo ya ha finalizado. | No quedan premios; abrir la instancia siguiente |
| No se pudo completar la operación por una falla del servidor. | No se registró ningún resultado. Volver a intentarlo y, si se repite, avisar al equipo técnico |
| El archivo comprimido está dañado o incompleto: vuelve a subirlo. | Volver a subir el archivo; si se repite, avisar al equipo técnico |
| La cola de trabajos no avanza... | Avisar al equipo técnico: los archivos y las listas no se van a procesar hasta que se resuelva |
| No se pudieron actualizar las agencias... | El servicio de agencias de la Lotería no respondió. Volver a intentarlo más tarde; si se repite, avisar al equipo técnico. Los tickets se pueden confirmar y sortear igual |
| Tu sesión venció. | Volver a iniciar sesión |

Si la importación no avanza o las listas no se preparan, avisar al equipo técnico: el proceso que las ejecuta puede estar detenido.

Si la pantalla del sorteo no reacciona, recargarla y hacer un clic sobre ella. Un sorteo ya realizado no se pierde: el ganador figura en la pantalla de la instancia.
