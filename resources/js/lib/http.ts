function getXsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * POST con JSON contra la propia aplicación, autenticado por sesión.
 * Lanza un Error con el mensaje del servidor si la respuesta no es exitosa.
 */
export async function postJson<T>(url: string, body: unknown, fallbackMessage: string): Promise<T> {
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-XSRF-TOKEN': getXsrfToken(),
        },
        body: JSON.stringify(body),
    });

    if (response.status === 401 || response.status === 419) {
        throw new Error('Tu sesión venció. Vuelve a iniciar sesión.');
    }

    const payload = await response.json().catch(() => null);

    if (!response.ok || payload === null) {
        throw new Error(payload?.error ?? payload?.message ?? fallbackMessage);
    }

    return payload as T;
}
