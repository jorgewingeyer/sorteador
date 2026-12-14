<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * El archivo guardado de una carga no se pudo leer como se esperaba (no se abre, no se ubica un bloque o
 * termina antes de tiempo). Su mensaje se le muestra al operador; cualquier otra falla de la cola, no.
 */
class ArchivoDeCargaIlegible extends RuntimeException {}
