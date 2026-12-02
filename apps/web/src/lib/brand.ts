import { brandVariables, type BrandColors } from '@qmenu/ui/contrast';

export const MENU_BACKGROUND = { light: '#FFFFFF', dark: '#121212' } as const;

const block = (vars: Record<string, string>) =>
  Object.entries(vars)
    .map(([k, v]) => `${k}:${v}`)
    .join(';');

/** CSS com as cores da marca do restaurante, ajustadas para contraste nos dois temas. */
export function brandCss(brand: BrandColors): string {
  // O menu usa fundo branco (claro) e quase preto (escuro): o contraste das cores da marca é calculado sobre esses fundos.
  const light = brandVariables(brand, MENU_BACKGROUND.light);
  const dark = brandVariables(brand, MENU_BACKGROUND.dark);
  return `:root{${block(light)}}@media (prefers-color-scheme: dark){:root{${block(dark)}}}`;
}
