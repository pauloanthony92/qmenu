/**
 * Contraste das cores da marca do restaurante (spec §6).
 * O restaurante escolhe a cor principal e a de destaque; o sistema ajusta-as
 * até cumprirem o contraste mínimo WCAG contra o fundo do tema.
 */
export type Hex = `#${string}`;

const CARVAO: Hex = '#24231F';
const CREME: Hex = '#F5EBDD';

const toRgb = (h: string): [number, number, number] => {
  const s = h.replace('#', '');
  return [0, 2, 4].map((i) => parseInt(s.slice(i, i + 2), 16)) as [number, number, number];
};
const toHex = (c: number[]): Hex =>
  `#${c.map((v) => Math.round(v).toString(16).padStart(2, '0')).join('').toUpperCase()}` as Hex;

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

export function mix(a: string, b: string, t: number): Hex {
  const x = toRgb(a);
  const y = toRgb(b);
  return toHex(x.map((v, i) => v + (y[i] - v) * t));
}

/** Escurece (fundo claro) ou clareia (fundo escuro) a cor até atingir o contraste mínimo. */
export function ensureContrast(color: string, background: string, min: number): Hex {
  const target = luminance(background) > 0.18 ? '#000000' : '#FFFFFF';
  for (let t = 0; t <= 1.0001; t += 0.02) {
    const m = mix(color, target, t);
    if (contrastRatio(m, background) >= min) return m;
  }
  return target as Hex;
}

/** Texto (carvão ou creme) com mais contraste sobre a cor dada. */
export function onColor(background: string): Hex {
  return contrastRatio(background, CARVAO) >= contrastRatio(background, CREME) ? CARVAO : CREME;
}

export interface BrandColors {
  primary: string;
  accent: string;
}

/** Variáveis CSS --qm-* para as cores da marca sobre um fundo. */
export function brandVariables(brand: BrandColors, background: string): Record<string, Hex> {
  const dark = luminance(background) < 0.18;
  const primary = ensureContrast(brand.primary, background, 3);
  const accent = ensureContrast(brand.accent, background, 3);
  return {
    '--qm-primary': primary,
    '--qm-on-primary': onColor(primary),
    '--qm-accent': accent,
    '--qm-on-accent': onColor(accent),
    '--qm-accent-text': ensureContrast(brand.accent, background, 4.5),
    '--qm-accent-soft': mix(brand.accent, background, dark ? 0.82 : 0.86),
  };
}

export const THEME_BACKGROUND = { light: CREME, dark: '#1C1B18' as Hex };
