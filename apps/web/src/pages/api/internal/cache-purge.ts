import type { APIRoute } from 'astro';
import { INTERNAL_SECRET, purgeHosts } from '../../../lib/site';

/** Chamado pelo Laravel (job PurgeSiteCache) quando o menu de um restaurante muda. */
export const POST: APIRoute = async ({ request }) => {
  const token = request.headers.get('authorization')?.replace(/^Bearer\s+/i, '');
  if (!INTERNAL_SECRET || token !== INTERNAL_SECRET) {
    return new Response(JSON.stringify({ message: 'Não autorizado.' }), { status: 401 });
  }

  const body = (await request.json().catch(() => null)) as { hosts?: unknown } | null;
  const hosts = Array.isArray(body?.hosts) ? body.hosts.filter((h): h is string => typeof h === 'string') : [];

  return new Response(JSON.stringify({ purged: purgeHosts(hosts) }), {
    headers: { 'Content-Type': 'application/json' },
  });
};
