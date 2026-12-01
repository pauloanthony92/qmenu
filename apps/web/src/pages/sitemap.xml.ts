import type { APIRoute } from 'astro';

// Sitemap da página pública (só no domínio principal).
export const GET: APIRoute = ({ locals }) => {
  if (!locals.landing) return new Response('Not found', { status: 404 });
  const base = `https://${locals.landingHost ?? 'qmenu.pt'}`;
  const urls = ['/', '/privacidade']
    .map((p) => `  <url><loc>${base}${p}</loc></url>`)
    .join('\n');
  const xml = `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">\n${urls}\n</urlset>\n`;
  return new Response(xml, { headers: { 'Content-Type': 'application/xml; charset=utf-8', 'Cache-Control': 'public, max-age=3600' } });
};
