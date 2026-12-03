import { brandVariables, contrastRatio, onColor, type BrandColors } from '@qmenu/ui/contrast';

export const MENU_BACKGROUND = { light: '#FFFFFF', dark: '#121212' } as const;

const block = (vars: Record<string, string>) =>
  Object.entries(vars)
    .map(([k, v]) => `${k}:${v}`)
    .join(';');

/** CSS com as cores da marca do restaurante, ajustadas para contraste nos dois temas. */
export function brandCss(brand: BrandColors): string {
  // O menu usa fundo branco (claro) e quase preto (escuro): o contraste das cores da marca é calculado sobre esses fundos.
  const light: Record<string, string> = brandVariables(brand, MENU_BACKGROUND.light);
  const dark: Record<string, string> = brandVariables(brand, MENU_BACKGROUND.dark);
  // A cor de destaque só aparece como FUNDO (etiquetas, contadores), sempre com texto on-accent por cima:
  // usa-se a cor verdadeira da marca, desde que o texto por cima se leia (4,5:1). O texto e os ícones
  // na cor de destaque usam --qm-accent-text, que continua escurecido para se ler sobre o fundo.
  // O mesmo para a cor principal: fundos (botões, categoria ativa, "+") com a cor verdadeira; contornos
  // de seleção e ícones sobre o fundo usam --qm-primary-ink, ajustada para se ver (como antes).
  for (const vars of [light, dark]) {
    vars['--qm-primary-ink'] = vars['--qm-primary'];
    const onP = onColor(brand.primary);
    if (contrastRatio(brand.primary, onP) >= 4.5) {
      vars['--qm-primary'] = brand.primary;
      vars['--qm-on-primary'] = onP;
    }
  }
  for (const vars of [light, dark]) {
    const on = onColor(brand.accent);
    if (contrastRatio(brand.accent, on) >= 4.5) {
      vars['--qm-accent'] = brand.accent;
      vars['--qm-on-accent'] = on;
    }
  }
  // Especificidade maior do que os tokens base (:root e :root:not([data-theme])), que são carregados
  // depois: sem isto, o verde e o laranja da QMenu ganhavam sempre às cores do restaurante.
  return `:root:root:root{${block(light)}}@media (prefers-color-scheme: dark){:root:root:root:not([data-theme="light"]){${block(dark)}}}`;
}
