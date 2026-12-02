import type { APIRoute } from 'astro';
import { forward, requestHost } from '../../../lib/proxy';

/** Pedido de reserva de mesa. O Laravel valida a hora e o número de pessoas. */
export const POST: APIRoute = async ({ request, clientAddress }) => {
  const body = await request.text();
  if (body.length > 5_000) return new Response(JSON.stringify({ message: 'Pedido demasiado grande.' }), { status: 413 });
  return forward(`/api/public/v1/sites/${encodeURIComponent(requestHost(request))}/reservations`, request, clientAddress, { method: 'POST', body });
};
