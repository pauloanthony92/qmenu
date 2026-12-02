import type { APIRoute } from 'astro';
import { API_URL } from '../lib/site';
import { requestHost } from '../lib/proxy';

/** Ícone da app do restaurante (180, 192 ou 512 px), gerado pelo Laravel a partir do logotipo. */
export const GET: APIRoute = async ({ params, request }) => {
  const size = params.size ?? '';
  if (!['180', '192', '512'].includes(size)) return new Response('Not found', { status: 404 });
  const res = await fetch(`${API_URL}/api/public/v1/sites/${encodeURIComponent(requestHost(request))}/icon/${size}`, { signal: AbortSignal.timeout(8000) }).catch(() => null);
  if (!res?.ok) return new Response('Not found', { status: 404 });
  return new Response(await res.arrayBuffer(), { headers: { 'Content-Type': 'image/png', 'Cache-Control': 'public, max-age=86400' } });
};
