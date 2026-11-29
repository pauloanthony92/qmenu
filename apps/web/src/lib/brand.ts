import { brandVariables, THEME_BACKGROUND, type BrandColors } from '@qmenu/ui/contrast';

const block = (vars: Record<string, string>) =>
  Object.entries(vars)
    .map(([k, v]) => `${k}:${v}`)
    .join(';');

/** CSS com as cores da marca do restaurante, ajustadas para contraste nos dois temas. */
export function brandCss(brand: BrandColors): string {
  const light = brandVariables(brand, THEME_BACKGROUND.light);
  const dark = brandVariables(brand, THEME_BACKGROUND.dark);
  return `:root{${block(light)}}@media (prefers-color-scheme: dark){:root{${block(dark)}}}`;
}
