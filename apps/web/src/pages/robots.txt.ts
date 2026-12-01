import type { APIRoute } from 'astro';

// Domínio principal: indica o sitemap. Nos restaurantes, tudo permitido (como até agora).
export const GET: APIRoute = ({ locals }) => {
  const lines = ['User-agent: *', 'Allow: /'];
  if (locals.landing) lines.push('', `Sitemap: https://${locals.landingHost ?? 'qmenu.pt'}/sitemap.xml`);
  return new Response(lines.join('\n') + '\n', { headers: { 'Content-Type': 'text/plain; charset=utf-8', 'Cache-Control': 'public, max-age=3600' } });
};
