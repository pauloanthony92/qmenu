import type { APIRoute } from 'astro';
import { forward, requestHost } from '../../../lib/proxy';

/** "Chamar empregado": o Laravel valida o QR da mesa e avisa a Sala. */
export const POST: APIRoute = async ({ request, clientAddress }) => {
  const host = requestHost(request);
  let body: { label?: unknown; token?: unknown } = {};
  try {
    body = JSON.parse(await request.text());
  } catch {}
  const label = typeof body.label === 'string' && /^[A-Za-z0-9-]{1,8}$/.test(body.label) ? body.label : null;
  if (!label || typeof body.token !== 'string') {
    return new Response(JSON.stringify({ message: 'Este QR já não é válido.' }), { status: 404, headers: { 'Content-Type': 'application/json' } });
  }
  return forward(`/api/public/v1/sites/${encodeURIComponent(host)}/tables/${encodeURIComponent(label)}/call`, request, clientAddress, {
    method: 'POST',
    body: JSON.stringify({ token: body.token }),
  });
};
