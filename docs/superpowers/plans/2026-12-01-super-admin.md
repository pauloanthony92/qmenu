# Super admin da QMenu — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Uma área `/admin` só para o super admin (com segundo fator) para acompanhar os restaurantes e a mensalidade, e para suspender, tirar do ar, dar dias grátis, isentar, marcar faturas e bloquear pessoas, com registo de cada ação.

**Architecture:** Dentro do Laravel + Inertia/Vue atual. Estados do admin em colunas próprias de `restaurants`/`users`, lidos por `Restaurant::acceptsOrders()`, `SiteController`, `EnsureRestaurantMember` e um middleware de bloqueio. A cobrança no Stripe é pausada/retomada/cancelada através do `BillingGateway` existente. Cada ação passa por `App\Admin\AdminActions`, que valida, aplica, regista em `admin_actions` e envia o email.

**Tech Stack:** Laravel 12, Inertia 2 + Vue 3, stripe-php, `pragmarx/google2fa` (TOTP) + `bacon/bacon-qr-code` (já instalado).

**Spec:** `docs/superpowers/specs/2026-12-01-super-admin-design.md`

## Global Constraints

- Português de Portugal; marca QMenu; páginas do admin desktop primeiro, utilizáveis no telemóvel.
- `users.is_super_admin` fora de `$fillable`; só por `php artisan qmenu:admin {email} [--remover]`.
- `/admin/*` exige super admin **e** TOTP confirmado na sessão; senão **404**.
- Motivo obrigatório (até 500 caracteres) em: suspender, tirar do ar, bloquear.
- Suspensão pelo admin: mesmo efeito da suspensão da mensalidade; **um pagamento não a levanta**; não passa sozinha a fora do ar.
- Fora do ar pelo admin: 410 "Este menu já não está disponível.", sem pré-visualização, sem pedidos; painel do dono usável.
- Stripe: suspender/tirar do ar → `pause_collection: {behavior: void}`; reativar (sem outra ação do admin ativa) → retomar; isentar → `cancel_at_period_end: true`. Se o Stripe falhar, a ação não se aplica.
- Estado mostrado (prioridade): Isento → Fora do ar pela QMenu → Suspenso pela QMenu → Fora do ar → Suspenso → Pagamento em falta → Ativo → Grátis.
- Receita mensal = (Ativo + Pagamento em falta, não isentos) × 1900 cêntimos.
- Email de suporte: `QMENU_SUPPORT_EMAIL` (config `qmenu.support_email`).
- Os testes e os ensaios (`tools/demo-check`: demo 13/13, registo 8/8) continuam a passar.

## Review Focus

1. Um utilizador normal que envie `is_super_admin=1` no registo ou no perfil nunca fica super admin — teste na Task 1.
2. Um super admin com sessão iniciada mas sem código TOTP nesta sessão recebe 404 em todas as rotas `/admin` (incluindo POST de ações) — teste na Task 1.
3. Uma pessoa bloqueada com sessão aberta perde o acesso no pedido seguinte (painel e API do painel), e o login diz "Esta conta está bloqueada. Contacte a QMenu." — teste na Task 2.
4. Restaurante suspenso pela QMenu que recebe `invoice.paid` continua suspenso e a fatura é emitida — teste na Task 3.
5. Falha do Stripe ao pausar a cobrança: o restaurante não fica suspenso, nada é registado como feito, e o admin vê o erro — teste na Task 5.

---

### Task 1: Super admin, segundo fator e acesso a `/admin`

**Files:**
- Create: migration `2026_12_02_000100_admin_columns.php` (`users`: `is_super_admin` bool default false, `two_factor_secret` text null (cast `encrypted`), `two_factor_recovery_codes` text null (cast `encrypted:array`), `two_factor_confirmed_at` timestamp null, `blocked_at` timestamp null, `blocked_reason` string null; `restaurants`: `admin_suspended_at`, `admin_suspended_reason`, `admin_offline_at`, `admin_offline_reason`)
- Create: `app/Console/Commands/ManageSuperAdmin.php` (`qmenu:admin {email} {--remover}`)
- Create: `app/Http/Middleware/EnsureSuperAdmin.php` (alias `super-admin`), `app/Http/Controllers/Admin/TwoFactorController.php`
- Create: `resources/js/pages/admin/TwoFactorSetup.vue`, `resources/js/pages/admin/TwoFactorChallenge.vue`
- Modify: `routes/web.php` (grupo `admin` com prefixo `/admin`), `app/Models/User.php` (casts; `is_super_admin` **não** em `$fillable`), `HandleInertiaRequests` (partilhar `auth.is_super_admin`), `AppSidebar.vue` ("Admin QMenu" só para super admin)
- Test: `tests/Feature/Admin/AdminAccessTest.php`

**Interfaces:**
- Produces: `EnsureSuperAdmin` — não autenticado ou não super admin → 404; super admin sem `two_factor_confirmed_at` → redirect `/admin/2fa/configurar`; com segredo mas sem `session('admin_2fa_at')` → redirect `/admin/2fa`. Rotas `/admin/2fa*` só exigem super admin.
- Produces: `GET /admin` (placeholder até à Task 4: página `admin/Dashboard` vazia com título "Admin QMenu").
- Códigos de recuperação: 8, de uso único.

- [ ] **Step 1: Testes:**
  - `test_command_grants_and_removes_super_admin` (`qmenu:admin ze@x.pt` → true; `--remover` → false; email inexistente → código 1 "Não existe nenhuma conta com esse email.").
  - `test_admin_is_hidden_from_everyone_else` (convidado, dono normal → `GET /admin` e `POST /admin/restaurantes/1/suspender` → 404).
  - `test_mass_assignment_never_grants_super_admin` (`POST /register` com `is_super_admin=1` e `PATCH /settings/profile` com `is_super_admin=1` → continua false).
  - `test_first_visit_requires_setting_up_the_second_factor` (super admin sem segredo → `/admin` redirect `/admin/2fa/configurar`; confirmar com código TOTP válido (gerado com `Google2FA::getCurrentOtp`) → `two_factor_confirmed_at` preenchido, recebe 8 códigos de recuperação, `/admin` → 200).
  - `test_each_session_asks_for_the_code` (segredo confirmado, sessão nova → `/admin` redirect `/admin/2fa`; código errado → erro "Código inválido."; código certo → 200; código de recuperação funciona uma vez só).
  - `test_without_the_code_admin_actions_are_not_found` (super admin sem código nesta sessão → `POST /admin/restaurantes/1/suspender` → 404).
- [ ] **Step 2:** Run `php artisan test --filter=AdminAccessTest`. Expected: FAIL.
- [ ] **Step 3:** `composer require pragmarx/google2fa`; implementar. QR do TOTP com `App\Support\QrCode::dataUri($otpauthUrl)`; emissor "QMenu".
- [ ] **Step 4:** Run testes, `npm run check`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(admin): super admin com segundo fator`.

### Task 2: Registo de ações e bloqueio de pessoas

**Files:**
- Create: migration `2026_12_02_000200_admin_actions.php` (`admin_actions`: id, `admin_id` → users, `restaurant_id` null → restaurants (nullOnDelete), `user_id` null → users (nullOnDelete), `action` string, `reason` text null, `data` json null, timestamps)
- Create: `app/Models/AdminAction.php`, `app/Admin/AdminLog.php`
- Create: `app/Http/Middleware/EnsureNotBlocked.php` (no grupo `web`, depois da autenticação)
- Modify: `app/Http/Requests/Auth/LoginRequest.php` (bloqueado → erro em `email`)
- Test: `tests/Feature/Admin/BlockedUserTest.php`

**Interfaces:**
- Produces: `AdminLog::record(User $admin, string $action, ?Restaurant $restaurant = null, ?User $user = null, ?string $reason = null, array $data = []): AdminAction`. Valores de `action`: `restaurant.suspend`, `restaurant.reactivate`, `restaurant.offline`, `restaurant.online`, `restaurant.extend_trial`, `restaurant.exempt`, `restaurant.unexempt`, `invoice.manual`, `user.block`, `user.unblock`.
- Produces: `User::isBlocked(): bool`.

- [ ] **Step 1: Testes:** `test_blocked_person_cannot_log_in` (mensagem "Esta conta está bloqueada. Contacte a QMenu."); `test_open_session_ends_on_the_next_request` (bloquear com sessão aberta → `GET /pedidos/sala` → redirect `/login`, deslogado); `test_admin_log_records_who_what_and_why` (`AdminLog::record` → linha com os campos).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat(admin): bloqueio de pessoas e registo de ações`.

### Task 3: Estados do admin nos restaurantes e no Stripe

**Files:**
- Modify: `app/Models/Restaurant.php` (casts; `acceptsOrders()` falso também com `admin_suspended_at` ou `admin_offline_at`)
- Create: `app/Admin/AdminState.php`
- Modify: `app/Http/Controllers/Api/Public/SiteController.php` e `OrderController.php` (`admin_offline_at` → 410, **também com `?preview=`**)
- Modify: `app/Http/Middleware/EnsureRestaurantMember.php` (só `admin_suspended_at` e a suspensão da mensalidade levam à Mensalidade; `admin_offline_at` sozinho deixa o painel)
- Modify: `app/Billing/HandlePaidInvoice.php` (não limpa `admin_*`), `app/Http/Controllers/Panel/SubscriptionController.php` + `Subscription.vue` (estado `admin_suspended` → "Suspenso pela QMenu. Contacte-nos: {support_email}.")
- Modify: `app/Billing/BillingGateway.php`, `StripeBillingGateway.php`, `FakeBillingGateway.php`
- Modify: `config/qmenu.php` (`support_email` ← `QMENU_SUPPORT_EMAIL`), `.env.example`
- Test: `tests/Feature/Admin/AdminStatesTest.php`

**Interfaces:**
- Produces: `AdminState::for(Restaurant): string` ∈ `exempt, admin_offline, admin_suspended, offline, suspended, past_due, active, trial` (prioridade dos Global Constraints) e `AdminState::LABELS` (PT: Isento, Fora do ar pela QMenu, Suspenso pela QMenu, Fora do ar, Suspenso, Pagamento em falta, Ativo, Grátis).
- Produces: `BillingGateway::pauseCollection(Restaurant): void`, `resumeCollection(Restaurant): void`, `cancelAtPeriodEnd(Restaurant): void` — sem `stripe_subscription_id`, não fazem nada; `FakeBillingGateway::$calls` regista `[método, restaurant_id]`.

- [ ] **Step 1: Testes:** `test_admin_suspension_stops_orders_and_a_payment_does_not_lift_it` (Review Focus 4: `invoice.paid` → fatura emitida, `admin_suspended_at` mantém-se, `acceptsOrders()` falso); `test_admin_offline_hides_the_site_and_the_preview_but_not_the_panel` (410 com e sem `?preview=`; dono → `GET /menu` 200); `test_admin_suspension_sends_the_team_to_the_subscription_page_with_a_message` (`subscription.state = admin_suspended`, `support_email`); `test_state_priority` (combinações → valores de `AdminState::for`); `test_gateway_calls_are_skipped_without_subscription`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar. Stripe: `subscriptions->update($id, ['pause_collection' => ['behavior' => 'void']])`, `['pause_collection' => '']`, `['cancel_at_period_end' => true]`.
- [ ] **Step 4:** Run testes, `npm run check`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(admin): estados do admin nos restaurantes e no Stripe`.

### Task 4: Resumo, lista e ficha dos restaurantes

**Files:**
- Create: `app/Http/Controllers/Admin/RestaurantsController.php` (`dashboard`, `index`, `show`)
- Create: `resources/js/pages/admin/Dashboard.vue`, `admin/Restaurants.vue`, `admin/Restaurant.vue`, `resources/js/layouts/AdminLayout.vue` (barra lateral própria: Resumo, Restaurantes, Registo de ações, "Voltar ao painel")
- Test: `tests/Feature/Admin/AdminRestaurantsTest.php`

**Interfaces:**
- Consumes: `AdminState`, `BillingStatus`, `AdminAction`.
- Produces props: `dashboard`: `{total, by_state: {<estado>: n}, new_this_week, published, unpublished, mrr_cents}`; `index`: `{restaurants: paginator(50) of {id, name, slug, owner: {name, email}|null, created_at, published, state, state_label}, filters: {q, state, published}}`; `show`: `{restaurant: {…dados, billing, team: [{id, name, email, role, blocked}], invoices, actions}, can: {extend_trial: bool, …}}`.

- [ ] **Step 1: Testes:** `test_dashboard_counts_each_restaurant_once_and_monthly_revenue` (restaurantes em vários estados → `by_state` soma = total; `mrr_cents` = (ativos + pagamento em falta não isentos) × 1900; `new_this_week`); `test_list_searches_by_name_slug_and_nif_and_filters_by_state` (q='taberna'; q='503504564'; state=admin_suspended; published=0; paginação 50); `test_restaurant_page_shows_team_billing_invoices_and_admin_history` (ficha com equipa e papéis, aviso "Este restaurante não tem dono com acesso" quando o único dono está bloqueado).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar; pesquisa e filtros no servidor (estado calculado em SQL com a mesma prioridade de `AdminState`, ou filtro em PHP sobre ids paginados — escolher SQL com `CASE`).
- [ ] **Step 4:** Run, `npm run check`, `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(admin): resumo, lista e ficha dos restaurantes`.

### Task 5: Ações do admin

**Files:**
- Create: `app/Admin/AdminActions.php`, `app/Http/Controllers/Admin/ActionsController.php`
- Create: mailables `app/Mail/Admin/RestaurantSuspendedByQMenu.php`, `RestaurantReactivatedByQMenu.php`, `RestaurantOfflineByQMenu.php`, `RestaurantOnlineByQMenu.php`, `TrialExtended.php`, `RestaurantExempted.php`, `RestaurantUnexempted.php`, `AccountBlocked.php`, `AccountUnblocked.php` (estendem `QMenuMail`, com motivo e email de suporte)
- Modify: `routes/web.php` (POST `/admin/restaurantes/{restaurant}/{suspender|reativar|tirar-do-ar|repor-no-ar|dias-gratis|isentar|retirar-isencao}`, POST `/admin/faturas/{invoice}/emitida`, POST `/admin/pessoas/{user}/{bloquear|desbloquear}`), `admin/Restaurant.vue` (botões com confirmação e motivo)
- Test: `tests/Feature/Admin/AdminActionsTest.php`

**Interfaces:**
- Produces: `AdminActions` com `suspend(User $admin, Restaurant $r, string $reason)`, `reactivate(User, Restaurant)`, `takeOffline(User, Restaurant, string $reason)`, `bringOnline(User, Restaurant)`, `extendTrial(User, Restaurant, int $days)` (1–90), `exempt(User, Restaurant)`, `unexempt(User, Restaurant)`, `markInvoiceIssued(User, SubscriptionInvoice, string $number, ?string $atcud, ?string $url)`, `block(User $admin, User $person, string $reason)`, `unblock(User, User)` — todas: chamadas ao Stripe **antes** de gravar (exceção → nada gravado, `ValidationException` "O Stripe não respondeu. Nada foi alterado."), `AdminLog::record`, `PurgeSiteCache` quando muda o site, email.

- [ ] **Step 1: Testes:**
  - `test_suspend_requires_a_reason_pauses_billing_logs_and_emails` (sem motivo → erro "Indique o motivo."; com motivo → `admin_suspended_at`, `FakeBillingGateway::$calls` tem `pauseCollection`, `AdminAction` `restaurant.suspend` com motivo, email ao dono).
  - `test_reactivate_resumes_billing_only_when_no_other_admin_action_is_active` (suspenso + fora do ar → reativar não chama `resumeCollection`; depois repor no ar → chama).
  - `test_stripe_failure_changes_nothing` (Review Focus 5: gateway falso configurado para lançar → 422 com a mensagem, sem `admin_suspended_at`, sem `AdminAction`).
  - `test_take_offline_purges_the_site_and_bring_online_restores_it`.
  - `test_extend_trial_reactivates_a_trial_suspension_and_is_refused_with_a_subscription` (suspenso pela mensalidade sem subscrição → `trial_ends_at` +14, `suspended_at` null, `billing_notices` null; com `stripe_subscription_id` → erro "O dono já tem cartão: gerir no Stripe.").
  - `test_exempt_cancels_at_period_end_and_unexempt_returns_to_normal`.
  - `test_mark_invoice_issued_by_hand_shows_it_and_emails_the_owner` (fatura `failed` → `issued` com número; email `SubscriptionInvoiceIssued`; `IssueSubscriptionInvoice` depois não chama o InvoiceXpress).
  - `test_block_and_unblock_a_person_but_never_a_super_admin` (bloquear super admin ou a si próprio → erro "Não é possível bloquear um super admin.").
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar `FakeBillingGateway::$fail` (bool) para o teste da falha.
- [ ] **Step 4:** Run, `npm run check`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(admin): ações sobre restaurantes e pessoas`.

### Task 6: Página do registo de ações, documentação e ensaio

**Files:**
- Modify: `app/Http/Controllers/Admin/RestaurantsController.php` (`log`: últimas ações paginadas, filtro por ação) e `resources/js/pages/admin/Log.vue`
- Modify: `README.md` (secção "Admin QMenu": criar super admin, segundo fator, ações, `QMENU_SUPPORT_EMAIL`)
- Create: `tools/demo-check/admin.mjs` (`npm run admin`): cria o super admin por comando, configura o segundo fator lendo o segredo da página (código gerado com `otplib`, dependência do `tools/demo-check`), vê o resumo, encontra pela pesquisa o restaurante criado por `registo.mjs`, suspende-o com motivo, confirma que o site recusa pedidos e que o dono vê "Suspenso pela QMenu", reativa, bloqueia e desbloqueia o dono.
- Test: `tests/Feature/Admin/AdminRestaurantsTest.php` (`test_log_lists_actions_newest_first`)

- [ ] **Step 1:** Teste `test_log_lists_actions_newest_first` e implementar a página.
- [ ] **Step 2:** Run `php artisan test`, `npm run check`, `npx astro check`. Expected: tudo verde.
- [ ] **Step 3:** Run `node admin.mjs`, `npm start` e `node registo.mjs` em `tools/demo-check`. Expected: admin ✓ em todos os passos, demo 13/13, registo 8/8.
- [ ] **Step 4:** Commit `feat(admin): registo de ações, documentação e ensaio`.
