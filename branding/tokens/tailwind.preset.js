// QMenu — preset Tailwind. Uso: presets: [require('./branding/tokens/tailwind.preset.js')]
const t = require('./tokens.json');
module.exports = {
  theme: {
    extend: {
      colors: t.color,
      fontFamily: {
        display: t.font.display.split(',').map(s => s.trim().replace(/'/g, '')),
        sans: t.font.body.split(',').map(s => s.trim().replace(/'/g, '')),
        mono: t.font.mono.split(',').map(s => s.trim().replace(/'/g, '')),
      },
      borderRadius: t.radius,
    },
  },
};
