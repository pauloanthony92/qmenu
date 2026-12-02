import type { APIRoute } from 'astro';
import { forward, requestHost } from '../../lib/proxy';

/** Horas livres: ?date=AAAA-MM-DD para reservar mesa; sem data, horas para levantar hoje. */
export const GET: APIRoute = async ({ url, request, clientAddress }) => {
  const date = url.searchParams.get('date') ?? '';
  if (date && !/^\d{4}-\d{2}-\d{2}$/.test(date)) return new Response(JSON.stringify({ slots: [] }), { status: 200 });
  const host = requestHost(request);
  return forward(`/api/public/v1/sites/${encodeURIComponent(host)}/slots${date ? `?date=${date}` : ''}`, request, clientAddress);
};
