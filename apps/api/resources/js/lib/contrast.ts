/**
 * Contraste de cores no painel (cópia mínima de packages/ui/src/contrast.ts).
 * O painel é compilado sozinho na Railway, sem o pacote partilhado, por isso fica aqui.
 */
const toRgb = (h: string): [number, number, number] => {
    const s = h.replace('#', '');
    return [0, 2, 4].map((i) => parseInt(s.slice(i, i + 2), 16)) as [number, number, number];
};
const toHex = (c: number[]): string => `#${c.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('').toUpperCase()}`;

export function luminance(hex: string): number {
    const [r, g, b] = toRgb(hex).map((v) => {
        const c = v / 255;
        return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}

export function contrastRatio(a: string, b: string): number {
    const x = luminance(a);
    const y = luminance(b);
    return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
}

const mix = (a: string, b: string, t: number) => {
    const x = toRgb(a);
    const y = toRgb(b);
    return toHex(x.map((v, i) => v + (y[i] - v) * t));
};

/** Escurece (fundo claro) ou clareia (fundo escuro) a cor até atingir o contraste mínimo. */
export function ensureContrast(color: string, background: string, min: number): string {
    const target = luminance(background) > 0.18 ? '#000000' : '#FFFFFF';
    for (let t = 0; t <= 1.0001; t += 0.02) {
        const m = mix(color, target, t);
        if (contrastRatio(m, background) >= min) return m;
    }
    return target;
}
