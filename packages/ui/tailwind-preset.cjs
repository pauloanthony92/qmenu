// QMenu — preset Tailwind v3 (painel Laravel/Inertia).
// Uso em tailwind.config.js: presets: [require('@qmenu/ui/tailwind-preset')]
// As cores semânticas apontam para as variáveis CSS de tokens.css, por isso seguem o tema claro/escuro.
const t = require('./tokens.json');
const fam = (s) => s.split(',').map((x) => x.trim().replace(/'/g, ''));
const semantic = Object.fromEntries(t.semantic.map((n) => [n, `var(--qm-${n})`]));

module.exports = {
  theme: {
    extend: {
      colors: { ...t.color, ...semantic },
      fontFamily: { display: fam(t.font.display), sans: fam(t.font.body), mono: fam(t.font.mono) },
      borderRadius: t.radius,
    },
  },
};
