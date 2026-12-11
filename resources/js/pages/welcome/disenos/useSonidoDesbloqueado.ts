import { useEffect } from 'react';
import { Sound } from './sonido';

/** El navegador solo permite sonido después de un clic o una tecla en la página. */
export function useSonidoDesbloqueado(): void {
    useEffect(() => {
        const habilitarSonido = () => Sound.unlock();
        window.addEventListener('pointerdown', habilitarSonido);
        window.addEventListener('keydown', habilitarSonido);

        return () => {
            window.removeEventListener('pointerdown', habilitarSonido);
            window.removeEventListener('keydown', habilitarSonido);
        };
    }, []);
}
