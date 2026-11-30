# QMenu pronta para apresentar — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** A demonstração com a Taberna do Largo e a Pastelaria Aurora corre de ponta a ponta sem surpresas, verificada por um teste automático no Chrome.

**Architecture:** Correções pontuais no Laravel (tarefas agendadas, filtro por dia de serviço, seletor de restaurante, comando de reposição) e no Astro (estado por visita), mais um guião automático em `tools/demo-check/` que conduz o Chrome contra os servidores locais.

**Tech Stack:** Laravel 12 (PHPUnit, scheduler), Vue 3 + Inertia, Astro 7 + Vue, puppeteer-core 23.11.1 com o Chrome instalado.

**Spec:** `docs/superpowers/specs/2026-11-30-demo-pronta-design.md`

## Global Constraints

- Textos visíveis em português de Portugal; a demo usa a Taberna do Largo e a Pastelaria Aurora.
- Pagamentos e faturas continuam simulados (`QMENU_PAYMENTS=fake`, `QMENU_INVOICING=fake`) e as indicações "Demo" e "sem validade fiscal" ficam visíveis.
- Pagamentos pendentes expiram aos **15 minutos**.
- Fecham sozinhas só as contas **sem nada por pagar**, com todos os pedidos servidos ou cancelados e **paradas há 30 minutos**; contas com valor em falta nunca fecham sozinhas.
- "Dia de serviço" = data no fuso do restaurante (`Order::service_date`).
- `qmenu:demo` recusa correr se `QMENU_PAYMENTS` ou `QMENU_INVOICING` não forem `fake`.
- Contas de demo: `demo@qmenu.pt` / `qmenu-demo` (dono de ambos) e `cozinha@qmenu.pt` / `qmenu-demo` (cozinha na Taberna). `test@example.com` fica para os testes.
- Os 91 testes existentes continuam a passar.

## Review Focus

1. `qmenu:demo` corrido duas vezes seguidas dá exatamente o mesmo estado (sem mesas, pedidos ou utilizadores duplicados) — teste na Task 5.
2. Uma conta com um pagamento ainda pendente (MB WAY à espera) não fecha sozinha mesmo com o resto a zero — teste na Task 3.
3. Trocar para um restaurante a que a pessoa não pertence dá 404 e não muda nada — teste na Task 4.
4. Um telemóvel com pedidos de uma conta que já fechou, ao abrir de novo o QR, começa vazio; se a conta ainda está aberta, mantém os pedidos — verificado no passo 8 do guião (Task 6).
5. Um pedido feito às 23:50 e outro às 00:10 do dia seguinte: a Cozinha às 00:20 mostra só o de 00:10 — teste na Task 2.

---

### Task 1: Verificação de tipos do painel sem erros

**Files:**
- Modify: `apps/api/tsconfig.json` (lista `types`)
- Modify: `apps/api/package.json` (script `check`)

- [ ] **Step 1:** Run `npx vue-tsc --noEmit` em `apps/api`. Expected: 2 erros (`./resources/js/types`, `vue/tsx`).
- [ ] **Step 2:** Em `tsconfig.json`, remover `vue/tsx` e `./resources/js/types` de `compilerOptions.types` e garantir que `resources/js/**/*.ts` e `**/*.vue` estão em `include` (os tipos em `resources/js/types` passam a entrar pelo `include`).
- [ ] **Step 3:** Juntar `"check": "vue-tsc --noEmit"` aos scripts de `package.json`.
- [ ] **Step 4:** Run `npm run check`. Expected: sem erros. Corrigir os erros de tipos reais que apareçam nas páginas novas (orders, menu, tables, settings).
- [ ] **Step 5:** Run `npm run build`. Expected: `built in`.
- [ ] **Step 6:** Commit `fix(painel): verificação de tipos sem erros`.

### Task 2: Cozinha e Sala mostram só o dia de serviço

**Files:**
- Modify: `apps/api/app/Support/LiveOrders.php` (`kitchen()`, `floor()`)
- Test: `apps/api/tests/Feature/LiveOrdersPanelTest.php`

**Interfaces:**
- Produces: `LiveOrders::serviceDate(Restaurant $r): string` (data `Y-m-d` no fuso do restaurante), usada por `kitchen()` e pela lista `ready` de `floor()`.

- [ ] **Step 1: Teste** `test_kitchen_only_shows_todays_service`: com a hora fixada em `2026-11-29 23:50` Lisboa, fazer um pedido; mudar para `2026-11-30 00:10`, fazer outro; às `00:20`, `GET /pedidos/cozinha` → `has('orders', 1)` e `orders.0.placed_at` é o de 00:10. Na Sala, a lista `ready` também só tem pedidos de hoje.
- [ ] **Step 2:** Run `php artisan test --filter=test_kitchen_only_shows_todays_service`. Expected: FAIL (2 pedidos).
- [ ] **Step 3:** Filtrar por `whereDate('service_date', $this->serviceDate($restaurant))` em `kitchen()` e na consulta `ready` de `floor()`. O estado das mesas continua a vir das contas abertas (uma conta aberta de ontem com valor em falta continua visível).
- [ ] **Step 4:** Run o teste e a suite `LiveOrdersPanelTest`. Expected: PASS.
- [ ] **Step 5:** Commit `fix(painel): cozinha e sala só com o dia de serviço`.

### Task 3: Tarefas agendadas — expirar pagamentos e fechar contas saldadas

**Files:**
- Create: `apps/api/app/Console/Commands/ExpireStalePayments.php` (`qmenu:expirar-pagamentos`)
- Create: `apps/api/app/Console/Commands/CloseSettledSessions.php` (`qmenu:fechar-contas`)
- Modify: `apps/api/routes/console.php` (agendar ambos `everyFiveMinutes()->withoutOverlapping()`)
- Test: `apps/api/tests/Feature/HousekeepingTest.php`

**Interfaces:**
- Consumes: `SettlePayment::failed(Payment, string)` (já existe; dispara `PaymentUpdated`), `Bill::remainingCents()`, `TableClosed` event.
- Produces: comandos `qmenu:expirar-pagamentos` e `qmenu:fechar-contas`, ambos devolvem o número tratado na saída (`"N pagamentos expirados."`, `"N contas fechadas."`).

- [ ] **Step 1: Testes:**
  - `test_pending_payments_expire_after_15_minutes`: pagamento `pending` criado há 16 min → `status = cancelled`, `failure_reason = 'O pagamento não foi confirmado a tempo.'`; um criado há 14 min fica `pending`.
  - `test_settled_idle_sessions_close`: conta com tudo pago, pedidos `served`, último movimento há 31 min → `closed_at` preenchido e `TableClosed` disparado.
  - `test_sessions_with_money_missing_never_close`: conta servida há 2 h com valor em falta → continua aberta.
  - `test_sessions_with_a_pending_payment_do_not_close`: conta com tudo pago exceto um pagamento `pending` recente → continua aberta.
  - `test_sessions_with_orders_in_progress_do_not_close`: pedido `preparing` → continua aberta.
- [ ] **Step 2:** Run `php artisan test --filter=HousekeepingTest`. Expected: FAIL (comandos inexistentes).
- [ ] **Step 3:** Implementar os dois comandos. "Parada há 30 minutos" = o mais recente entre `opened_at`, `orders.status_changed_at` e `payments.updated_at` da conta é anterior a `now()->subMinutes(30)`. Fechar = `closed_at = now()` + `TableClosed::dispatch`.
- [ ] **Step 4:** Agendar em `routes/console.php`. Run `php artisan schedule:list`. Expected: os dois comandos a cada 5 minutos.
- [ ] **Step 5:** Run testes. Expected: PASS. README: `php artisan schedule:work` na secção de correr localmente.
- [ ] **Step 6:** Commit `feat: expirar pagamentos pendentes e fechar contas saldadas`.

### Task 4: Seletor de restaurante no painel

**Files:**
- Modify: `apps/api/routes/web.php` (`POST /restaurante/{restaurant}` → `panel.switch-restaurant`)
- Create: `apps/api/app/Http/Controllers/Panel/SwitchRestaurantController.php`
- Modify: `apps/api/app/Http/Middleware/HandleInertiaRequests.php` (partilhar `restaurants: [{id, name}]` da pessoa)
- Modify: `apps/api/resources/js/components/AppLogo.vue` ou `AppSidebar.vue` (lista para trocar quando há mais de um)
- Modify: `apps/api/resources/js/types/index.ts` (`SharedData.restaurants`)
- Test: `apps/api/tests/Feature/LiveOrdersPanelTest.php`

**Interfaces:**
- Consumes: `CurrentRestaurant::switchTo(Restaurant)`.
- Produces: rota `POST /restaurante/{restaurant}`, redireciona para `/pedidos/sala` com `success = "A trabalhar em {nome}."`.

- [ ] **Step 1: Testes:** `test_switches_to_another_restaurant_of_the_team` (dono de ambos troca para a Aurora → `/pedidos/cozinha` mostra pedidos da Aurora, prop `restaurant.name = 'Pastelaria Aurora'`); `test_cannot_switch_to_a_restaurant_outside_the_team` → 404 e o restaurante atual não muda.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar controlador (procura o restaurante em `$user->restaurants()`, 404 se não existir) e a lista na barra lateral (só aparece com 2+ restaurantes; o atual marcado).
- [ ] **Step 4:** Run testes e `npm run check && npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(painel): trocar de restaurante`.

### Task 5: Comando de reposição `qmenu:demo`

**Files:**
- Create: `apps/api/app/Console/Commands/ResetDemo.php` (`qmenu:demo`)
- Create: `apps/api/database/seeders/DemoStateSeeder.php` (pedidos, pagamentos e contas do estado inicial)
- Modify: `apps/api/database/seeders/DemoRestaurantsSeeder.php` (aceitar horário 00:00–23:59 quando pedido)
- Test: `apps/api/tests/Feature/ResetDemoTest.php`

**Interfaces:**
- Consumes: `DemoRestaurantsSeeder`, `PlaceOrder`, `StartPayment`, `SettlePayment::succeeded`, `Order::moveTo`, `PurgeSiteCache`.
- Produces: `php artisan qmenu:demo` imprime as linhas `Painel: http://localhost:8000/login (demo@qmenu.pt / qmenu-demo)`, `Mesa 7: <url>`, `Mesa 12: <url>`, `Aurora: <url>`.

- [ ] **Step 1: Testes:**
  - `test_refuses_outside_demo_mode`: com `qmenu.payments = stripe` → código de saída 1 e mensagem `"O modo de demonstração só corre com pagamentos e faturas simulados."`.
  - `test_builds_the_presentation_state`: depois de correr → Taberna aberta às 03:00 de segunda; mesa 3 com pedido `preparing`; mesa 5 com pedido `ready`; mesa 9 `served` com valor em falta; mesa 12 com conta fechada e pagamento `succeeded` com `invoice_status = issued`; Aurora com pedido `preparing`; `demo@qmenu.pt` dono de ambos; `cozinha@qmenu.pt` com papel `kitchen` na Taberna.
  - `test_running_twice_gives_the_same_state`: contar restaurantes, mesas, pedidos, pagamentos e utilizadores depois da 1.ª e da 2.ª execução → iguais.
- [ ] **Step 2:** Run `php artisan test --filter=ResetDemoTest`. Expected: FAIL.
- [ ] **Step 3:** Implementar: apaga pedidos, contas, pagamentos e o menu dos dois restaurantes de demo (só esses), corre `DemoRestaurantsSeeder` com horário 00:00–23:59, cria utilizadores, constrói o estado com as ações reais (não inserções diretas) para o estado ser coerente, dispara `PurgeSiteCache` para os dois e imprime os endereços.
- [ ] **Step 4:** Run testes. Expected: PASS.
- [ ] **Step 5:** Commit `feat: comando qmenu:demo para preparar apresentações`.

### Task 6: Estado da visita no telemóvel

**Files:**
- Modify: `apps/web/src/components/order/OrderApp.vue` (guardar e limpar por conta de mesa)

**Interfaces:**
- Consumes: prop `tableSessionId: string | null` (já passada por `MenuPage.astro` a partir da validação do QR).
- Produces: comportamento — ao montar, se existem pedidos guardados de uma conta (`orders[].session_id`) diferente de `tableSessionId` (incluindo `tableSessionId = null`), apagar pedidos e carrinho guardados. Balcão (sem mesa): apagar pedidos guardados com mais de 12 horas (`placed_at`).

- [ ] **Step 1:** Implementar a limpeza em `OrderApp.vue` antes do primeiro `refresh()`.
- [ ] **Step 2:** Run `npx astro check` e `npm run build` em `apps/web`. Expected: 0 erros, `Complete!`.
- [ ] **Step 3:** A verificação de comportamento é o passo 8 do guião (Task 7).
- [ ] **Step 4:** Commit `fix(site): cada visita à mesa começa limpa`.

### Task 7: Guião automático da demo

**Files:**
- Create: `tools/demo-check/package.json` (dependência `puppeteer-core@23.11.1`, script `start`)
- Create: `tools/demo-check/run.mjs`
- Create: `tools/demo-check/.gitignore` (`node_modules/`, `capturas/`)
- Modify: `README.md` (secção "Antes de uma apresentação")

**Interfaces:**
- Consumes: `php artisan qmenu:demo` (corre-o no arranque e lê os endereços impressos), servidores em `localhost:8000`, `*.localhost:4321`, Reverb `8080`, fila e scheduler.
- Produces: `npm start` em `tools/demo-check` → 13 linhas `✓ Passo N: <título>` ou `✗ Passo N: <título> — <motivo>`, capturas em `tools/demo-check/capturas/NN-<nome>.png`, código de saída 0 só se todos passarem. Caminho do Chrome por `CHROME_PATH`, por omissão `C:/Program Files/Google/Chrome/Application/chrome.exe`.

- [ ] **Step 1:** Implementar os 13 passos da tabela do spec, cada um com a verificação da coluna "O que tem de se ver"; dois contextos de browser para os dois telemóveis (390×844) e um para o painel (1280×900). O passo 10 lê o QR da captura com `jsqr` + `pngjs` e confirma que abre a mesa certa.
- [ ] **Step 2:** Run (com os servidores ligados) `npm start`. Expected: lista de passos; os que falharem entram na Task 8.
- [ ] **Step 3:** README: secção "Antes de uma apresentação" (ligar servidores, `php artisan qmenu:demo`, `npm start` em `tools/demo-check`, abrir os endereços).
- [ ] **Step 4:** Commit `test: guião automático da demonstração`.

### Task 8: Corrigir o que o guião revelar

**Files:** conforme as falhas encontradas.

- [ ] **Step 1:** Para cada passo `✗`: reproduzir, escrever o teste PHPUnit que a prova quando a falha é do Laravel, corrigir, voltar a correr o guião.
- [ ] **Step 2:** Run `php artisan test`, `npm run check` (painel), `npx astro check` (site) e o guião. Expected: tudo verde, 13 `✓`.
- [ ] **Step 3:** Commit por correção, com a mensagem a dizer o passo do guião que corrige.
