import type { APIRoute } from 'astro';
import { THEME_BACKGROUND } from '@qmenu/ui/contrast';

/** Manifesto da app do restaurante: instalar o menu no ecrã principal abre-o como uma app. */
export const GET: APIRoute = ({ locals }) => {
  const site = locals.site;
  if (!site) return new Response('Not found', { status: 404 });
  const r = site.restaurant;
  const manifest = {
    name: r.name,
    short_name: r.name.length > 12 ? r.name.split(/\s+/)[0].slice(0, 12) : r.name,
    description: `Menu de ${r.name}`,
    lang: r.default_locale === 'en' ? 'en' : 'pt-PT',
    start_url: '/?app=1',
    scope: '/',
    display: 'standalone',
    background_color: THEME_BACKGROUND.light,
    theme_color: r.brand.primary,
    icons: [
      { src: '/icon-192.png', sizes: '192x192', type: 'image/png', purpose: 'any' },
      { src: '/icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'any' },
      { src: '/icon-512.png', sizes: '512x512', type: 'image/png', purpose: 'maskable' },
    ],
  };
  return new Response(JSON.stringify(manifest), {
    headers: { 'Content-Type': 'application/manifest+json', 'Cache-Control': 'public, max-age=3600' },
  });
};
