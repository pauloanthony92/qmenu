# Menus inferiores e "Chamar empregado" — design aprovado + plano

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans. Aprovado na conversa ("Os dois", "Sim, juntar", "vai diretamente": sem protótipo).

**Goal:** barra inferior no menu do cliente (Menu · Pedido · Conta · Empregado) e no painel em telemóvel (Sala · Cozinha · Menu · Mais); o cliente chama o empregado e a Sala vê e marca "Atendido" em tempo real.

## Design
- Cliente (só quando pode pedir): Menu (volta ao menu, topo), Pedido (carrinho ou estado; contador de itens), Conta (cinzenta sem conta aberta), Empregado (confirmação → aviso à Sala; espera de 2 min). Balcão: só Menu e Pedido. A barra "Ver pedido · total" continua por cima quando há itens no carrinho. Os ecrãs de carrinho/estado/conta deixam espaço para a barra.
- Painel em ecrãs < md: Sala (com contador de chamadas por atender), Cozinha, Menu, Mais (abre o menu lateral). No computador nada muda.
- Chamadas: tabela `waiter_calls` (restaurant_id, table_id, answered_at, answered_by, timestamps). Endpoint público `POST /api/public/v1/sites/{host}/tables/{label}/call` `{token}` → 201 criada; 200 `{already:true}` se a mesma mesa tem chamada por atender há < 2 min; 404 QR inválido; limite próprio `waiter` 6/min por IP. Evento `waiter.called` / `waiter.answered` no canal privado `restaurants.{id}.orders`. Sala: lista "Mesa X chama o empregado · há N min" + botão Atendido (`POST /pedidos/chamadas/{call}/atendido`, qualquer membro). Chamadas por atender há mais de 2 h deixam de aparecer.

## Tasks
1. API: migração, modelo `WaiterCall`, endpoint público + limiter, eventos, `LiveOrders::floor()['calls']`, rota Atendido, partilha `waiter_calls` (contagem) para o contador do painel. Teste `tests/Feature/WaiterCallTest.php`.
2. Painel: `MobileBottomNav.vue` no layout do painel (md:hidden), Sala com as chamadas e som, ouvir `.waiter.called`/`.waiter.answered`. `npm run build` + vue-tsc.
3. Menu público: barra no `OrderApp.vue`, rota Astro `pages/api/tables/call.ts`, i18n PT/EN. Ensaio `tools/demo-check/barra.mjs`; ensaios existentes verdes.
4. Publicar e verificar em produção.
