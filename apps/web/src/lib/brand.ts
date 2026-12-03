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
  // Especificidade maior do que os tokens base (:root e :root:not([data-theme])), que são carregados
  // depois: sem isto, o verde e o laranja da QMenu ganhavam sempre às cores do restaurante.
  return `:root:root:root{${block(light)}}@media (prefers-color-scheme: dark){:root:root:root:not([data-theme="light"]){${block(dark)}}}`;
}
