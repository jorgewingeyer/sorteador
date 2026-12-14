import { animate, type JSAnimation } from 'animejs';

type Objetivos = Parameters<typeof animate>[0];
type Parametros = Parameters<typeof animate>[1];

/**
 * Anima con anime.js y recuerda cada animación y cada espera de una escena. Al desmontarla,
 * `detener` cancela todo y resuelve las esperas: el flujo del sorteo nunca queda esperando.
 */
export class Animador {
    private readonly animaciones = new Set<JSAnimation>();
    private readonly esperas = new Set<() => void>();

    animar(objetivos: Objetivos, parametros: Parametros): JSAnimation {
        const alTerminar = parametros.onComplete;
        const animacion: JSAnimation = animate(objetivos, {
            ...parametros,
            onComplete: (self: JSAnimation) => {
                this.animaciones.delete(animacion);
                alTerminar?.(self);
            },
        });
        this.animaciones.add(animacion);

        return animacion;
    }

    /** Resuelve al terminar la animación, o enseguida si la escena se desmonta. */
    jugar(objetivos: Objetivos, parametros: Parametros): Promise<void> {
        return new Promise((resolve) => {
            const listo = () => {
                this.esperas.delete(listo);
                resolve();
            };
            this.esperas.add(listo);
            const alTerminar = parametros.onComplete;
            this.animar(objetivos, {
                ...parametros,
                onComplete: (self: JSAnimation) => {
                    alTerminar?.(self);
                    listo();
                },
            });
        });
    }

    /** Espera, o termina enseguida si la escena se desmonta. */
    esperar(ms: number): Promise<void> {
        return new Promise((resolve) => {
            const temporizador = window.setTimeout(() => listo(), ms);
            const listo = () => {
                clearTimeout(temporizador);
                this.esperas.delete(listo);
                resolve();
            };
            this.esperas.add(listo);
        });
    }

    detener(): void {
        this.animaciones.forEach((animacion) => animacion.cancel());
        this.animaciones.clear();
        [...this.esperas].forEach((listo) => listo());
    }
}
