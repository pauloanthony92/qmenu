import type { APIRoute } from 'astro';
import { forward } from '../../../../lib/proxy';

/** "Vou pagar ao empregado" (dinheiro ou terminal): a Sala confirma quando receber. */
export const POST: APIRoute = async ({ params, request, clientAddress }) => {
  const id = params.id ?? '';
  if (!/^[0-9A-Za-z]{26}$/.test(id)) return new Response(JSON.stringify({ message: 'Conta inválida.' }), { status: 404 });
  const body = await request.text();
  if (body.length > 10_000) return new Response(JSON.stringify({ message: 'Pedido demasiado grande.' }), { status: 413 });
  return forward(`/api/public/v1/table-sessions/${id}/outside`, request, clientAddress, { method: 'POST', body });
};
