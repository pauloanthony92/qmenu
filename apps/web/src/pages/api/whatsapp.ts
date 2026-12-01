import type { APIRoute } from 'astro';
import { forward, requestHost } from '../../lib/proxy';

/** Consentimento do cliente para promoções por WhatsApp; o Laravel valida o QR da mesa e o número. */
export const POST: APIRoute = async ({ request, clientAddress }) => {
  const host = requestHost(request);
  const body = await request.text();
  if (body.length > 2_000) {
    return new Response(JSON.stringify({ message: 'Pedido demasiado grande.' }), { status: 413 });
  }
  return forward(`/api/public/v1/sites/${encodeURIComponent(host)}/whatsapp`, request, clientAddress, { method: 'POST', body });
};
