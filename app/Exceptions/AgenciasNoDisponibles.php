<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * No se pudo traer el catálogo del servicio de agencias: falta configurarlo, no responde, rechaza las
 * credenciales o devuelve algo que no es la lista esperada. Su mensaje se le muestra al operador y nunca
 * incluye la contraseña ni el token.
 */
class AgenciasNoDisponibles extends RuntimeException {}
