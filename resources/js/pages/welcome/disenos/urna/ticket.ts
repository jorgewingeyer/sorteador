import * as THREE from 'three';
import { canvasTex, layoutText, textureFromCanvas } from '../tres';
import { halfPlane, star } from './formas';

/** El papel ganador: una hoja de ancho 1 que se despliega sobre la bisagra del medio. */
export interface Ticket {
    group: THREE.Group;
    top: THREE.Group;
    w: number;
    h: number;
    presented: boolean;
    rest: THREE.Vector3;
    glow: THREE.Sprite | null;
    glowRest: THREE.Vector3;
}

const FONT_PX = 230;
const FRANJA = 200;
/** Al menos este ancho, para que el número se lea nítido. */
const ANCHO_MINIMO = 1500;
/** Topes para un código muy largo; un número de hasta 18 cifras queda por debajo. */
const ANCHO_MAXIMO = 6000;
const ALTO_MAXIMO = 1250;

/**
 * Medidas del lienzo del ticket en píxeles, y cuánto se achica la letra para que un código muy
 * largo entre sin que el lienzo crezca sin límite.
 */
export function medidasDelTicket(
    anchoDelTexto: number,
    altoDeRenglon: number,
    renglones: number,
): { w: number; h: number; escala: number } {
    const escala = Math.min(1, (ANCHO_MAXIMO - 420) / anchoDelTexto);
    const w = Math.ceil(Math.max(anchoDelTexto * escala + 420, ANCHO_MINIMO));
    const h = Math.round(
        Math.max(
            FRANJA + 300 + altoDeRenglon * escala * renglones,
            Math.min(w * 0.52, ALTO_MAXIMO),
        ),
    );

    return { w, h, escala };
}

/** Ticket nacarado con franja de color, esquinas redondeadas y muescas en la línea del doblez. */
export function armarTicket(renglones: string[]): Ticket {
    const texto = layoutText(renglones, FONT_PX);
    const { w, h, escala } = medidasDelTicket(
        texto.maxW,
        texto.lineH,
        renglones.length,
    );
    const fontPx = FONT_PX * escala;
    const lineH = texto.lineH * escala;
    const franja = FRANJA;
    const silueta = (ctx: CanvasRenderingContext2D) => {
        ctx.beginPath();
        ctx.roundRect(0, 0, w, h, 70);
        ctx.fill();
        ctx.globalCompositeOperation = 'destination-out';
        for (const x of [0, w]) {
            ctx.beginPath();
            ctx.arc(x, h / 2, 46, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.globalCompositeOperation = 'source-over';
    };

    const lienzo = document.createElement('canvas');
    lienzo.width = w;
    lienzo.height = h;
    const ctx = lienzo.getContext('2d') as CanvasRenderingContext2D;
    const nacar = ctx.createLinearGradient(0, 0, w, h);
    nacar.addColorStop(0, '#ffffff');
    nacar.addColorStop(0.55, '#f8f2ff');
    nacar.addColorStop(1, '#efe4ff');
    ctx.fillStyle = nacar;
    silueta(ctx);
    ctx.save();
    ctx.globalCompositeOperation = 'source-atop';
    const banda = ctx.createLinearGradient(0, 0, w, 0);
    banda.addColorStop(0, '#6a2bd0');
    banda.addColorStop(0.5, '#b04be0');
    banda.addColorStop(1, '#ff5fc8');
    ctx.fillStyle = banda;
    ctx.fillRect(0, 0, w, franja);
    const brillo = ctx.createLinearGradient(0, 0, 0, franja);
    brillo.addColorStop(0, 'rgba(255,255,255,.28)');
    brillo.addColorStop(0.5, 'rgba(255,255,255,0)');
    ctx.fillStyle = brillo;
    ctx.fillRect(0, 0, w, franja);
    ctx.strokeStyle = 'rgba(123,63,196,.35)';
    ctx.lineWidth = 4;
    ctx.beginPath();
    ctx.roundRect(36, franja + 34, w - 72, h - franja - 70, 40);
    ctx.stroke();
    ctx.restore();
    ctx.fillStyle = 'rgba(255,255,255,.9)';
    star(ctx, 120, franja / 2, 34, 8);
    star(ctx, w - 120, franja / 2, 34, 8);
    star(ctx, 180, franja / 2 - 40, 14, 4);
    star(ctx, w - 180, franja / 2 + 40, 14, 4);
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillStyle = '#ffffff';
    ctx.font = '800 64px Montserrat, sans-serif';
    ctx.letterSpacing = '22px';
    ctx.fillText('NÚMERO', w / 2 + 11, franja / 2 + 4);
    ctx.letterSpacing = '0px';
    ctx.font = `900 ${fontPx}px Montserrat, sans-serif`;
    const alto = lineH * renglones.length;
    const arriba = franja + (h - franja - alto) / 2;
    const tinta = ctx.createLinearGradient(0, arriba, 0, arriba + alto);
    tinta.addColorStop(0, '#6a22b8');
    tinta.addColorStop(1, '#2a0a52');
    ctx.fillStyle = tinta;
    renglones.forEach((renglon, i) =>
        ctx.fillText(renglon, w / 2, arriba + lineH * (i + 0.5)),
    );

    const mascara = canvasTex(
        Math.round(w / 4),
        Math.round(h / 4),
        (m, mw, mh) => {
            m.fillStyle = '#000';
            m.fillRect(0, 0, mw, mh);
            m.scale(mw / w, mh / h);
            m.fillStyle = '#fff';
            silueta(m);
        },
        false,
    );
    const TW = 1;
    const TH = h / w;
    const frente = new THREE.MeshBasicMaterial({
        map: textureFromCanvas(lienzo),
        transparent: true,
        toneMapped: false,
    });
    const dorso = new THREE.MeshStandardMaterial({
        color: '#efe6ff',
        roughness: 0.6,
        side: THREE.BackSide,
        alphaMap: mascara,
        transparent: true,
    });
    const group = new THREE.Group();
    const abajo = halfPlane(TW, TH, false);
    group.add(new THREE.Mesh(abajo, frente), new THREE.Mesh(abajo, dorso));
    const top = new THREE.Group();
    const encima = halfPlane(TW, TH, true);
    top.add(new THREE.Mesh(encima, frente), new THREE.Mesh(encima, dorso));
    top.rotation.x = Math.PI * 0.985;
    group.add(top);
    group.traverse((objeto) => {
        objeto.renderOrder = 10;
    });

    return {
        group,
        top,
        w: TW,
        h: TH,
        presented: false,
        rest: new THREE.Vector3(),
        glow: null,
        glowRest: new THREE.Vector3(),
    };
}
