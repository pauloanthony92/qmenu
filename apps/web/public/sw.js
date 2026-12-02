// Service worker mínimo: torna o menu instalável. Não guarda nada em cache (os preços e o estado
// dos pedidos vêm sempre da rede); sem rede, mostra uma página curta a pedir ligação.
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (event) => event.waitUntil(self.clients.claim()));
self.addEventListener('fetch', (event) => {
  if (event.request.mode !== 'navigate') return;
  event.respondWith(
    fetch(event.request).catch(
      () =>
        new Response(
          '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sem ligação</title><body style="font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px;text-align:center"><div><h1 style="font-size:22px">Sem ligação à internet</h1><p>O menu precisa de internet para mostrar os preços e os pedidos. Tente outra vez daqui a pouco.</p><button onclick="location.reload()" style="min-height:44px;padding:0 20px;font:inherit;font-weight:600">Tentar de novo</button></div></body>',
          { headers: { 'Content-Type': 'text/html; charset=utf-8' } },
        ),
    ),
  );
});
