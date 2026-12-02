import type { APIRoute } from 'astro';
import { forward } from '../../../../lib/proxy';

/** Paga online uma encomenda. O valor é o total da encomenda, calculado pelo Laravel. */
export const POST: APIRoute = async ({ params, request, clientAddress }) => {
  const id = params.id ?? '';
  if (!/^[0-9A-Za-z]{26}$/.test(id)) return new Response(JSON.stringify({ message: 'Encomenda inválida.' }), { status: 404 });
  const body = await request.text();
  if (body.length > 5_000) return new Response(JSON.stringify({ message: 'Pedido demasiado grande.' }), { status: 413 });
  return forward(`/api/public/v1/orders/${id}/payments`, request, clientAddress, { method: 'POST', body });
};
