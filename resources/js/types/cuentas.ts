/** Una cuenta en la sección Cuentas del administrador. */
export interface Cuenta {
    id: number;
    nombre: string;
    correo: string;
    es_administrador: boolean;
    /** Todavía no cambió la contraseña que generó el sistema. */
    debe_cambiar_contrasena: boolean;
    /** Fecha y hora de la desactivación, o null si está activa. */
    desactivada_en: string | null;
    /** Tiene activada la verificación en dos pasos. */
    dos_pasos: boolean;
    creada_en: string | null;
}

/** Respuesta del alta o del restablecimiento: la contraseña llega una sola vez. */
export interface ContrasenaGenerada {
    message: string;
    contrasena: string;
}

/** Contraseña recién generada que se muestra al administrador, con la cuenta a la que pertenece. */
export interface ContrasenaParaEntregar {
    titulo: string;
    nombre: string;
    correo: string;
    contrasena: string;
}
