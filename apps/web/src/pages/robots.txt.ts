import type { APIRoute } from 'astro';

/** Regras para os motores de busca, com o mapa do site deste domínio. As páginas de reserva individuais ficam de fora. */
export const GET: APIRoute = ({ request, url }) => {
  const host = (request.headers.get('x-forwarded-host')?.split(',')[0] ?? request.headers.get('host') ?? url.host).split(':')[0];
  const body = `User-agent: *\nAllow: /\nDisallow: /api/\nDisallow: /reserva/\nDisallow: /m/\n\nSitemap: https://${host}/sitemap.xml\n`;
  return new Response(body, { headers: { 'Content-Type': 'text/plain; charset=utf-8', 'Cache-Control': 'public, max-age=3600' } });
};
