import type { APIRoute } from 'astro';
import { forward, requestHost } from '../../../lib/proxy';

/** Envia um pedido do carrinho para o Laravel, que recalcula preços e valida tudo. */
export const POST: APIRoute = async ({ request, clientAddress }) => {
  const host = requestHost(request);
  const body = await request.text();
  if (body.length > 20_000) {
    return new Response(JSON.stringify({ message: 'Pedido demasiado grande.' }), { status: 413 });
  }
  return forward(`/api/public/v1/sites/${encodeURIComponent(host)}/orders`, request, clientAddress, { method: 'POST', body });
};
