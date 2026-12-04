"""Gera os ficheiros do logótipo QMenu: o símbolo Q seguido de "Menu" em Sora Bold, com "Menu" a verde.

Uso: python branding/logo/gerar-logo.py <caminho para Sora[wght].ttf>
A Sora (OFL) é convertida em contornos, por isso os SVG não dependem de nenhuma fonte instalada.
As proporções seguem o logótipo do site: símbolo de 34 px, texto de 30 px, encostado ao símbolo.
"""
import sys
from pathlib import Path

from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.ttLib import TTFont
from fontTools.varLib.instancer import instantiateVariableFont

ROOT = Path(__file__).resolve().parents[2]
font = instantiateVariableFont(TTFont(sys.argv[1]), {"wght": 700})
upm = font["head"].unitsPerEm
cmap = font.getBestCmap()
glyphs = font.getGlyphSet()
hhea = font["hhea"]

ICON, SIZE, TRACK, OVERLAP = 34.0, 30.0, -0.035, 3.0  # px, como no site
s = SIZE / upm
# Caixa da linha com line-height 1, centrada no símbolo (como no CSS), subida 1 px.
asc, desc = hhea.ascent, -hhea.descent
top = (ICON - SIZE) / 2 - 1
baseline = top + (SIZE - (asc + desc) * s) / 2 + asc * s

pen = SVGPathPen(glyphs)
x = ICON - OVERLAP
for ch in "Menu":
    name = cmap[ord(ch)]
    glyphs[name].draw(TransformPen(pen, (s, 0, 0, -s, x, baseline)))
    x += glyphs[name].width * s + TRACK * SIZE
word = pen.getCommands()
width = round(x - TRACK * SIZE + 1, 2)


def logo(q: str, handle: str, menu: str) -> str:
    k = ICON / 64
    return f"""<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {width} {ICON:g}" width="{width * 4:g}" height="{ICON * 4:g}" role="img" aria-label="QMenu"><title>QMenu</title>
  <g transform="scale({k:g})"><defs><mask id="m" maskUnits="userSpaceOnUse" x="0" y="0" width="64" height="64">
    <rect width="64" height="64" fill="#fff"/>
    <line x1="37" y1="37" x2="62" y2="62" stroke="#000" stroke-width="15" stroke-linecap="round"/></mask></defs>
  <rect x="6" y="6" width="46" height="46" rx="15" fill="none" stroke="{q}" stroke-width="8" mask="url(#m)"/>
  <rect x="21" y="21" width="16" height="16" rx="5" fill="{q}"/>
  <line x1="44" y1="44" x2="56" y2="56" stroke="{handle}" stroke-width="8" stroke-linecap="round"/></g>
  <path fill="{menu}" d="{word}"/>
</svg>
"""


LIME, LIME_DARK, PETROL, CARVAO, WHITE = "#CFEA6E", "#6E9A1E", "#0F3340", "#24231F", "#FFFFFF"
variants = {
    # fundo escuro: Q branco, cabo e "Menu" em lima
    "negativo": logo(WHITE, LIME, LIME),
    # fundo claro: Q petróleo, cabo e "Menu" num verde mais escuro (o lima não se lê em branco)
    "principal": logo(PETROL, "#9BBF2A", LIME_DARK),
    "carvao": logo(CARVAO, "#9BBF2A", LIME_DARK),
}
targets = {
    "negativo": ["branding/logo/qmenu-logo-negativo.svg", "apps/api/public/images/qmenu-logo-branco.svg", "apps/web/public/landing/qmenu-logo-branco.svg"],
    "principal": ["branding/logo/qmenu-logo.svg", "apps/api/public/images/qmenu-logo.svg", "apps/web/public/landing/qmenu-logo.svg"],
    "carvao": ["branding/logo/qmenu-logo-carvao.svg"],
}
for v, paths in targets.items():
    for p in paths:
        (ROOT / p).write_text(variants[v], encoding="utf-8")
        print(p)
print("largura", width, "altura", ICON)
