# Mensalidade da QMenu — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Cada restaurante tem 14 dias grátis sem cartão e depois paga 19 € + IVA por mês pelo Stripe Billing, recebe a fatura do InvoiceXpress da QMenu, e é suspenso (e mais tarde tirado do ar) se não pagar.

**Architecture:** O estado da mensalidade vive na tabela `restaurants` e é calculado por `App\Billing\BillingStatus`. Um `BillingGateway` (Stripe ou simulado) cria o Checkout e o Portal; os webhooks do Stripe Billing e um comando agendado (`qmenu:mensalidades`) movem o estado. As faturas da QMenu usam o `InvoiceXpressProvider` com as credenciais da QMenu.

**Tech Stack:** Laravel 12 (scheduler, mail, jobs), stripe-php (já instalado), InvoiceXpress API v2.

**Spec:** `docs/superpowers/specs/2026-12-01-registo-e-mensalidade-design.md` (secção "Como funciona — mensalidade"). Depende do plano `2026-12-01-registo-guiado.md` (`trial_ends_at`, `nif`, `published_at`).

## Global Constraints

- Preço: **1900 cêntimos + IVA** por mês, um plano; IVA pela região fiscal: `continente` 23, `madeira` 22, `acores` 16 (configuração `qmenu.billing.vat`).
- 14 dias grátis contados pela QMenu (`trial_ends_at`); nada no Stripe até ao cartão. Checkout com `trial_end = trial_ends_at` quando ainda no futuro.
- Avisos (painel e email): dia 10 ("Faltam 4 dias…"), último dia, pagamento falhado, suspensão, reativação, 7 dias antes de sair do ar.
- Suspensão: período grátis acabado sem cartão, ou 7 dias depois de um pagamento falhado sem resolução, ou fim do período pago depois de cancelar.
- Suspenso: menu público visível; pedidos e pagamentos pela QMenu desligados; painel só com `/mensalidade` (e sair/perfil).
- Suspenso há 30 dias: o site sai do ar com a página "Este menu já não está disponível." (HTTP 410); nada é apagado; pagar reativa tudo.
- Fatura da QMenu por cada fatura do Stripe paga: 19,00 € + IVA da região, nome fiscal, NIF, morada fiscal, "QMenu — mensalidade de <mês> <ano>"; enviada por email; falha final → email para `QMENU_BILLING_ALERT_EMAIL`.
- Modo simulado `QMENU_BILLING=fake`; restaurantes de demo (`taberna`, `aurora`) isentos (`billing_exempt = true`).
- Nunca cobrar antes do fim dos 14 dias nem duas vezes o mesmo mês (webhooks idempotentes pelo id do evento/fatura).

## Review Focus

1. Webhook repetido do Stripe (mesmo `invoice.paid` duas vezes) não emite duas faturas da QMenu — teste na Task 4.
2. Pagar depois de suspenso (ou depois de sair do ar) volta a ligar pedidos e o site sem perder menu nem mesas — teste na Task 4.
3. Um restaurante suspenso com clientes à mesa: o menu abre, mas pedir é recusado com mensagem clara ("Os pedidos estão fechados neste momento.") e não 500 — teste na Task 2.
4. Dono que adiciona o cartão no dia 3: a primeira cobrança é no dia 14 (Checkout com `trial_end`), não no dia 3 — teste na Task 3.
5. Restaurante isento (demo) nunca é suspenso pelo comando agendado — teste na Task 5.

---

### Task 1: Estado da mensalidade

**Files:**
- Create: `apps/api/database/migrations/2026_12_01_000200_billing_columns.php`
- Create: `apps/api/app/Billing/BillingStatus.php`, `apps/api/app/Enums/BillingState.php`
- Modify: `apps/api/config/qmenu.php` (`billing` => `driver` (`QMENU_BILLING`, por omissão `fake`), `price_cents` 1900, `vat` [continente 23, madeira 22, acores 16], `stripe_price_id`, `stripe_webhook_secret`, `alert_email`, `invoicexpress_account`, `invoicexpress_key`), `.env.example`
- Modify: `apps/api/app/Models/Restaurant.php`, `DemoRestaurantsSeeder.php` (isentos)
- Test: `apps/api/tests/Unit/BillingStatusTest.php`

**Interfaces:**
- Produces colunas: `billing_exempt bool`, `legal_name`, `billing_address`, `billing_postcode`, `billing_city`, `billing_region` (`continente|madeira|acores`), `stripe_customer_id`, `stripe_subscription_id`, `subscription_status string null` (`active|past_due|canceled`), `paid_until timestamp null`, `past_due_since timestamp null`, `suspended_at timestamp null`, `offline_at timestamp null`.
- Produces `BillingState` enum: `Exempt, Trial, Active, PastDue, Suspended, Offline`; `BillingStatus::for(Restaurant): BillingState`; `BillingStatus::trialDaysLeft(Restaurant): ?int`; `Restaurant::acceptsOrders(): bool` (falso em Suspended/Offline); `BillingStatus::vatRate(Restaurant): int`.

- [ ] **Step 1: Testes** (`BillingStatusTest`): trial no dia 3 → `Trial`, `trialDaysLeft = 11`; isento → `Exempt`; `suspended_at` → `Suspended`; `offline_at` → `Offline`; `subscription_status=active` → `Active`; `past_due` → `PastDue`; `vatRate` por região.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat(mensalidade): estado da mensalidade`.

### Task 2: Efeitos da suspensão

**Files:**
- Modify: `apps/api/app/Actions/PlaceOrder.php`, `app/Actions/StartPayment.php` (recusar se `! acceptsOrders()`), `SiteController` (`ordering_enabled` falso quando suspenso; `410` com `{"message":"Este menu já não está disponível."}` quando `Offline`)
- Create: `apps/api/app/Http/Middleware/EnsureSubscriptionActive.php` (no grupo do painel: Suspended/Offline → redirect `/mensalidade`, exceto `/mensalidade*`, `/settings*`, `logout`)
- Modify: `apps/web/src/pages/index.astro`, `m/[mesa].astro`, `components/NotFound.astro` (410 → página "Este menu já não está disponível.")
- Test: `apps/api/tests/Feature/SuspensionTest.php`

- [ ] **Step 1: Testes:** `test_suspended_restaurant_shows_the_menu_but_refuses_orders` (site 200, `ordering_enabled=false`; `POST orders` → 422 `ordering`); `test_suspended_panel_only_opens_the_subscription_page`; `test_offline_site_answers_gone`; `test_active_and_trial_restaurants_are_unaffected`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** Run, `npx astro check`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(mensalidade): suspensão sem página em branco`.

### Task 3: Página Mensalidade, dados de faturação e Checkout

**Files:**
- Create: `apps/api/app/Billing/BillingGateway.php` (interface), `StripeBillingGateway.php`, `FakeBillingGateway.php`; ligar em `AppServiceProvider` por `qmenu.billing.driver`
- Create: `apps/api/app/Http/Controllers/Panel/SubscriptionController.php`, `apps/api/resources/js/pages/settings/Subscription.vue`
- Modify: `routes/web.php` (`GET /mensalidade`, `PUT /mensalidade/dados`, `POST /mensalidade/cartao`, `POST /mensalidade/gerir`, `GET /mensalidade/voltar`), `AppSidebar.vue` ("Mensalidade"), `HandleInertiaRequests.php` (partilhar `billing: {state, trial_days_left}` para o aviso no topo a partir do dia 10)
- Test: `apps/api/tests/Feature/SubscriptionTest.php`

**Interfaces:**
- `BillingGateway::checkoutUrl(Restaurant $r, string $successUrl, string $cancelUrl): string` — cria/atualiza o cliente Stripe (nome fiscal, NIF como tax id `eu_vat` `PT…`, morada, email do dono), sessão `mode=subscription` com o preço e a taxa de IVA da região, `subscription_data.trial_end = trial_ends_at` se no futuro, `metadata.restaurant_id`.
- `BillingGateway::portalUrl(Restaurant $r, string $returnUrl): string`.
- `FakeBillingGateway`: `checkoutUrl` devolve `/mensalidade/voltar?simulado=1` e, ao voltar, marca `subscription_status=active`, `paid_until = max(trial_ends_at, now) + 1 mês` e dispara o mesmo tratamento de "fatura paga" da Task 4.

- [ ] **Step 1: Testes:** `test_page_shows_state_price_and_trial_days` (19 € + IVA, total 23,37 € para continente); `test_billing_details_are_required_before_adding_a_card` (sem nome fiscal → erros PT); `test_card_added_on_day_3_charges_only_after_the_trial` (gateway falso regista `trial_end` = `trial_ends_at`); `test_banner_appears_from_day_10` (`billing.trial_days_left = 4` partilhado).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar. Página: estado em destaque ("Grátis até 15 dez · faltam 11 dias" / "Ativa · próxima cobrança 15 jan" / "Pagamento em falta" / "Suspensa"), dados de faturação, botão "Adicionar cartão", "Gerir cartão ou cancelar", lista de faturas (Task 4), indicação "Modo de demonstração" quando `fake`.
- [ ] **Step 4:** Run, `npm run check`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(mensalidade): página da mensalidade e checkout`.

### Task 4: Webhooks e fatura da QMenu

**Files:**
- Create: `apps/api/app/Http/Controllers/StripeBillingWebhookController.php` (`POST /api/stripe/billing-webhook`, segredo `qmenu.billing.stripe_webhook_secret`)
- Create: `apps/api/app/Billing/HandlePaidInvoice.php`, `apps/api/app/Jobs/IssueSubscriptionInvoice.php`, `apps/api/database/migrations/2026_12_01_000300_subscription_invoices.php` (`subscription_invoices`: restaurant_id, stripe_invoice_id único, period_start, net_cents, vat_rate, vat_cents, status `pending|issued|failed`, number, atcud, url, attempts)
- Modify: `apps/api/app/Invoicing/InvoiceXpressProvider.php` (extrair `issue(string $account, string $apiKey, array $document): array`; o método por restaurante passa a delegar; documento aceita `name`, `address`, `postcode`, `city`)
- Create: `apps/api/app/Mail/SubscriptionInvoiceIssued.php`, `BillingAlert.php`
- Test: `apps/api/tests/Feature/BillingWebhookTest.php`

**Interfaces:** `HandlePaidInvoice::handle(Restaurant $r, string $stripeInvoiceId, CarbonImmutable $periodStart, CarbonImmutable $periodEnd): void` — idempotente por `stripe_invoice_id`; põe `subscription_status=active`, `paid_until=periodEnd`, limpa `past_due_since`, `suspended_at`, `offline_at`; cria `subscription_invoices` e despacha `IssueSubscriptionInvoice`.

Eventos: `checkout.session.completed` (guarda ids), `invoice.paid` (→ `HandlePaidInvoice`; ignora faturas de 0 €), `invoice.payment_failed` (`past_due`, `past_due_since` se vazio, email ao dono), `customer.subscription.deleted` (`canceled`; suspensão em `paid_until` pelo comando da Task 5).

- [ ] **Step 1: Testes:** `test_requires_a_valid_signature`; `test_paid_invoice_activates_and_issues_one_qmenu_invoice` (repetir o evento → 1 fatura; `FakeInvoicingProvider` recebe 1900 + 23 %, nome fiscal, NIF, "QMenu — mensalidade de dezembro 2026"); `test_paying_after_suspension_or_offline_restores_everything`; `test_failed_payment_marks_past_due_and_emails_the_owner` (`Mail::fake`); `test_invoice_that_keeps_failing_alerts_qmenu` (após as tentativas → `BillingAlert` para `alert_email`, estado `failed`).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat(mensalidade): webhooks e fatura da QMenu`.

### Task 5: Comando diário e avisos por email

**Files:**
- Create: `apps/api/app/Console/Commands/BillingHousekeeping.php` (`qmenu:mensalidades`), `apps/api/app/Mail/TrialEndingSoon.php`, `TrialEnded.php`, `RestaurantSuspended.php`, `RestaurantReactivated.php`, `GoingOfflineSoon.php` (+ vistas markdown em PT com a marca QMenu)
- Modify: `routes/console.php` (`hourly()->withoutOverlapping()`), colunas `billing_notices json` em `restaurants` para não repetir avisos
- Modify: `README.md` (secção "Mensalidade": variáveis, webhook, modo simulado)
- Test: `apps/api/tests/Feature/BillingHousekeepingTest.php`

**Regras** (cada uma uma só vez por restaurante e por ciclo, registadas em `billing_notices`):
- Trial, faltam ≤ 4 dias → `TrialEndingSoon`; último dia → idem com texto "termina hoje".
- Trial acabado e sem subscrição → `suspended_at = now`, `TrialEnded`.
- `past_due_since` há ≥ 7 dias → `suspended_at`, `RestaurantSuspended`.
- `canceled` e `paid_until` passado → `suspended_at`, `RestaurantSuspended`.
- `suspended_at` há 23 dias → `GoingOfflineSoon`; há ≥ 30 dias → `offline_at = now`, `PurgeSiteCache`.
- Isentos ignorados. Reativação (Task 4) envia `RestaurantReactivated`.

- [ ] **Step 1: Testes** (hora fixada com `CarbonImmutable::setTestNow`): `test_warns_on_day_10_and_last_day_once_each`; `test_suspends_when_trial_ends_without_card`; `test_suspends_7_days_after_a_failed_payment`; `test_canceled_stays_active_until_paid_until`; `test_goes_offline_after_30_days_suspended_with_a_warning_7_days_before`; `test_exempt_restaurants_are_never_suspended`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** Run `php artisan test`, `npm run check`, `npx astro check`, e o guião `tools/demo-check` (13/13 — demo isenta). Expected: tudo verde.
- [ ] **Step 5:** Commit `feat(mensalidade): avisos, suspensão e saída do ar automáticas`.
