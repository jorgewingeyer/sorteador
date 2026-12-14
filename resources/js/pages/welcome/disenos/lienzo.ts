/** Estrella de `puntas` puntas en un lienzo 2D, lista para `fill()`. */
export function starPath(
    ctx: CanvasRenderingContext2D,
    cx: number,
    cy: number,
    outer: number,
    inner: number,
    puntas: number,
): void {
    ctx.beginPath();
    for (let i = 0; i < puntas * 2; i++) {
        const radio = i % 2 ? inner : outer;
        const angulo = -Math.PI / 2 + (i * Math.PI) / puntas;
        const x = cx + Math.cos(angulo) * radio;
        const y = cy + Math.sin(angulo) * radio;
        if (i === 0) ctx.moveTo(x, y);
        else ctx.lineTo(x, y);
    }
    ctx.closePath();
}
