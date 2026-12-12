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
7. [Cargar los premios](#7-cargar-los-premios)
8. [Activar el sorteo](#8-activar-el-sorteo)
9. [Preparar la pantalla principal](#9-preparar-la-pantalla-principal)
10. [Realizar el sorteo](#10-realizar-el-sorteo)
11. [Entregar los premios](#11-entregar-los-premios)
12. [Otras tareas](#12-otras-tareas)
13. [Mensajes y qué hacer](#13-mensajes-y-qué-hacer)

## 1. Conceptos

Un **sorteo** es el evento completo, por ejemplo "Sorteo Aniversario". Se compone de una o más **instancias**, que son las fechas en que se sortea.

El **padrón** es el archivo con las personas inscriptas y sus números de cartón. De él sale la **lista** de cada instancia: los cartones que participan en esa fecha.

Lo que se sortea es el número de cartón. Cada cartón figura una sola vez en la lista, aunque pertenezca a más de una persona. Si sale un cartón compartido, todos sus titulares figuran como ganadores de un único premio, que se entrega una sola vez.

Un cartón gana una sola vez por sorteo: el que gana en una instancia queda afuera de las demás.

## 2. Ingreso al sistema

Abrir la dirección del sistema, presionar **Iniciar Sesión** e ingresar el correo y la contraseña. Si la cuenta tiene activada la verificación en dos pasos, el sistema pide además el código de la aplicación del teléfono.

![Pantalla de ingreso](imagenes/01-ingreso.png)

Las cuentas las crea el equipo técnico; no hay registro abierto. Quien olvidó su contraseña puede pedir un enlace desde **¿Olvidaste tu contraseña?**

Cada persona debe usar su propia cuenta: el sistema registra quién realizó cada sorteo.

## 3. La lista de sorteos

Es la primera pantalla después de ingresar. Cada renglón muestra el sorteo, lo que le falta para poder sortearse y su próxima fecha.

![Lista de sorteos](imagenes/02-lista-de-sorteos.png)

El botón **Continuar** o **Abrir** lleva a la página del sorteo. **Ocultar** saca de la lista los sorteos viejos sin borrar nada; se vuelven a ver con **Ver ocultos**. El sorteo activo no se puede ocultar.

## 4. Crear un sorteo

1. Presionar **Nuevo sorteo**.
2. Escribir el nombre. Es el que se ve en la pantalla principal durante la transmisión.
3. Completar el nombre y la fecha de cada instancia. **Agregar otra** propone el día siguiente a la misma hora. Para quitar una, usar la cruz.
4. Si el sorteo lleva un diseño propio para la pantalla principal, elegirlo en **Diseño de la pantalla**. Si no, dejar **Usar el general** (ver [Diseño y sonido](#diseño-y-sonido)).
5. Presionar **Crear y continuar**.

![Nuevo sorteo](imagenes/03-nuevo-sorteo.png)

Se abre la página del sorteo. Después se pueden agregar más instancias y corregir nombres y fechas.

## 5. La página del sorteo

Reúne todo lo necesario: padrón, premios e instancias. El recuadro superior indica qué falta. Cuando dice **Todo listo**, se puede sortear.

![Página del sorteo](imagenes/04-pagina-del-sorteo.png)

Cada instancia muestra su estado. Los más frecuentes son:

| Estado | Significado |
|---|---|
| Falta el padrón | Todavía no se cargó ningún archivo |
| Cargando el padrón | La importación está en curso |
| Faltan premios | La instancia no tiene premios asignados |
| Falta preparar la lista | Hay padrón, pero la lista no está armada. Presionar **Preparar lista** |
| Empezó con el padrón anterior | Ya tiene ganadores y después se cargó otro padrón |
| Lista, falta activar el sorteo | Está completa, pero el sorteo está inactivo |
| Preparada | Está completa; se sortea en la fecha indicada |
| Lista para sortear | Se puede sortear ahora |
| Finalizada | Se sortearon todos sus premios |

**Editar**, en cada instancia, permite corregir el nombre y la fecha hasta que finaliza. **Agregar instancia** suma una fecha nueva.

## 6. Cargar el padrón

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

## 7. Cargar los premios

1. En la página del sorteo, presionar **Agregar premios** o **Editar premios**.
2. En **Aplicar a**, marcar las instancias que tendrán esos premios.
3. Escribir el nombre del premio. Si ya existe en el catálogo, elegirlo; si no, presionar **Crear**.
4. Indicar la cantidad. Las flechas cambian el orden.
5. Presionar **Guardar**.

![Premios](imagenes/05-premios.png)

El orden define el puesto. Se sortea del último puesto al primero, de modo que el premio mayor queda para el final.

Las instancias que ya tienen ganadores no se pueden elegir. Para agregar o quitar premios en una instancia empezada, usar la sección **Premios** de su propia pantalla; los que ya se empezaron a sortear no se pueden quitar.

## 8. Activar el sorteo

Solo puede haber un sorteo activo a la vez. El activo es el que se muestra en la pantalla principal y el único que se puede sortear.

El primer sorteo que se crea queda activo. Para cambiarlo, abrir la página del otro sorteo y presionar **Activar sorteo**: el anterior se desactiva. La página indica cuál es el activo en ese momento.

## 9. Preparar la pantalla principal

La pantalla principal es la que se transmite. Se abre en la dirección del sistema, sin iniciar sesión.

![Pantalla principal](imagenes/07-pantalla-principal.jpg)

1. En la computadora que se transmite, abrir la dirección del sistema sin iniciar sesión, por ejemplo en una ventana privada. Así no se ven el botón de sortear ni el acceso al panel.
2. Hacer un clic en cualquier lugar de la pantalla. Los navegadores no reproducen sonido hasta que hay una interacción.
3. Dejar la ventana abierta y a la vista. Sigue al sorteo activo sin necesidad de recargarla.

La operación se hace desde otra computadora o ventana, con la sesión iniciada.

### Diseño y sonido

La pantalla principal puede mostrarse con distintos diseños según la ocasión. El diseño cambia la animación de la cuenta regresiva y del cartón ganador, los colores y el sonido. No cambia el sorteo.

En el menú, **Pantalla** reúne los ajustes:

- **Diseño general**: el que se usa cuando el sorteo activo no tiene uno propio. **Clásico** es el diseño habitual.
- **Sonido de la pantalla**: activa o silencia el sonido en todas las pantallas y en todos los diseños. Conviene silenciarlo cuando la transmisión lleva su propio audio.
- **Ahora en pantalla**: indica qué sorteo y qué diseño se están mostrando, y si el diseño es el del sorteo o el general.
- **Vista previa**: abre el diseño en una pestaña nueva con un sorteo de muestra. La barra inferior permite probar números de 5 y de 18 cifras, uno con letras, un sorteo que no se realiza y el sonido. No afecta a la pantalla que está al aire ni realiza ningún sorteo. Conviene usarla para ensayar el diseño en la computadora que se transmite.

Los cambios se aplican al presionar **Guardar**.

Un sorteo puede tener su propio diseño: se elige en **Diseño de la pantalla** al crearlo, o después con **Editar nombre** en su página. La opción **Usar el general** deja el de la página **Pantalla**.

Las pantallas abiertas cambian solas, sin recargarlas, en uno o dos segundos. Si el cambio llega durante un sorteo, se aplica después: al cerrar el ganador o al comenzar el sorteo siguiente.

Los diseños disponibles son **Clásico**, **Urna de sorteo**, **Bolillero clásico**, **Máquina de aire**, los tres de Navidad (**Regalo sorpresa**, **Esferas del árbol** y **Árbol de luces**) y **Año Nuevo · Reloj y fuegos artificiales**. Todos, salvo el Clásico y Esferas del árbol, usan animaciones en tres dimensiones. Si la computadora no puede mostrarlas, los diseños de Navidad usan una versión más simple y los demás muestran el Clásico. Si un diseño no carga, también muestra el Clásico. En todos los casos el cartón ganador aparece igual.

El navegador reproduce sonido recién después de un clic en la página. Vale también para la vista previa.

## 10. Realizar el sorteo

1. En la página del sorteo, presionar **Ir a sortear** en la instancia que corresponde.
2. Verificar el premio que figura en **Se sortea ahora**.
3. Presionar **Ejecutar Sorteo** y confirmar.

![Instancia lista para sortear](imagenes/06-instancia.png)

En la pantalla principal comienza la cuenta regresiva. Al terminar se realiza el sorteo y aparece el cartón ganador. En el panel, el ganador se agrega a la lista sin recargar la página.

![Cartón ganador en la pantalla principal](imagenes/08-pantalla-ganador.jpg)

Los números de cartón de más de siete cifras se muestran en grupos de tres para facilitar la lectura. La separación no forma parte del número.

El botón permanece bloqueado durante diez segundos, en todas las computadoras, para que no se superpongan dos sorteos. Cuando vuelve a habilitarse se puede sortear el premio siguiente.

El cartón ganador queda en la pantalla principal hasta el próximo sorteo.

Cuando se sortearon todos los premios, la instancia finaliza y la pantalla principal pasa a la siguiente.

Una instancia se puede sortear desde el día programado, a cualquier hora. No se puede sortear antes.

## 11. Entregar los premios

Los ganadores figuran en la pantalla de la instancia, el más reciente primero.

![Ganadores de la instancia](imagenes/10-ganadores.png)

1. Presionar **Entregar** en el renglón del ganador.
2. Verificar el nombre y el documento de quien retira. El sistema propone los del ganador.
3. Si corresponde, adjuntar una foto y agregar observaciones.
4. Presionar **Registrar Entrega**.

![Registro de entrega](imagenes/09-entrega.png)

El estado pasa a **Entregado**. Con **Ver** se consultan los datos, la foto y el comprobante, que se descarga en PDF.

La entrega no se puede deshacer desde el sistema. Si el cartón es compartido y se entregó a un titular, los demás figuran como **Entregado a otro titular**.

## 12. Otras tareas

### Consultar inscriptos

En **Participantes** se elige un sorteo y se ven el historial de importaciones y el listado de inscriptos. Se puede buscar por nombre, documento o cartón y filtrar por ganadores.

![Participantes](imagenes/11-participantes.png)

### Catálogo de premios

En **Premios** se ven todos los premios y en qué sorteos se usan. **Nuevo premio** agrega uno al catálogo.

### Corregir un sorteo

En la página del sorteo, **Editar nombre** permite cambiar el nombre, la descripción y el diseño de la pantalla.

### Resetear ganadores

Borra a los ganadores de un sorteo para volver a sortearlo. Se encuentra en **Participantes**. Es irreversible: las instancias vuelven a quedar pendientes y hay que preparar sus listas otra vez. El sistema lo rechaza si algún premio ya fue entregado. La opción **Todos los sorteos visibles** no alcanza a los sorteos ocultos.

### Cuenta y contraseña

En el menú del usuario, abajo a la izquierda, **Ajustes** permite cambiar el nombre, el correo, la contraseña y el tema, y activar la verificación en dos pasos.

## 13. Mensajes y qué hacer

| Mensaje | Qué hacer |
|---|---|
| El correo o la contraseña no son correctos. | Verificar los datos. Después de varios intentos hay que esperar un minuto |
| El sorteo no está activo. | Activarlo desde su página |
| La instancia está programada para el... | Esperar a esa fecha o corregirla con **Editar** |
| No hay participantes habilitados para este sorteo. | Presionar **Limpiar y Cargar Participantes** y verificar que haya un padrón cargado |
| La lista de participantes se armó con un padrón anterior. | Presionar **Limpiar y Cargar Participantes** |
| La última importación todavía se está procesando. | Esperar a que termine |
| La última importación quedó incompleta. | Volver a importar el archivo completo |
| No hay más premios configurados para sortear. | Agregar premios a la instancia |
| Hay un sorteo en curso. Espere a que se muestre el resultado. | Esperar a que el botón se habilite |
| El turno venció o ya se usó. | Presionar **Ejecutar Sorteo** otra vez |
| Esta instancia de sorteo ya ha finalizado. | No quedan premios; abrir la instancia siguiente |
| Tu sesión venció. | Volver a iniciar sesión |

Si la importación no avanza o las listas no se preparan, avisar al equipo técnico: el proceso que las ejecuta puede estar detenido.

Si la pantalla principal no reacciona, recargarla y hacer un clic sobre ella. Un sorteo ya realizado no se pierde: el ganador figura en la pantalla de la instancia.
