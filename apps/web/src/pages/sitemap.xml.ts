import type { APIRoute } from 'astro';

/**
 * Mapa do site para os motores de busca. No domínio principal: a página pública, como funciona e a privacidade.
 * No domínio de um restaurante: o menu e, se estiverem ligadas, as páginas de encomenda e de reserva.
 */
export const GET: APIRoute = ({ locals, request, url }) => {
  const host = (request.headers.get('x-forwarded-host')?.split(',')[0] ?? request.headers.get('host') ?? url.host).split(':')[0];
  const base = locals.site ? locals.site.canonical_url.replace(/\/$/, '') : `https://${locals.landingHost ?? host}`;
  const paths = locals.site
    ? ['/', ...(locals.site.takeaway?.enabled ? ['/encomendar'] : []), ...(locals.site.reservations?.enabled ? ['/reservar'] : [])]
    : locals.landing
      ? ['/', '/como-funciona', '/privacidade']
      : [];
  if (!paths.length) return new Response('Not found', { status: 404 });
  const body =
    '<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n' +
    paths.map((p) => `  <url><loc>${base}${p === '/' ? '/' : p}</loc></url>`).join('\n') +
    '\n</urlset>\n';
  return new Response(body, { headers: { 'Content-Type': 'application/xml; charset=utf-8', 'Cache-Control': 'public, max-age=3600' } });
};
