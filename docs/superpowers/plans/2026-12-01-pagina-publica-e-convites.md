# Página pública, pedidos de apresentação e convites — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `qmenu.pt` passa a ser a página pública (Astro) com formulário "Pedir apresentação"; o painel muda para `app.qmenu.pt` e só se cria conta com um convite enviado pelo admin.

**Architecture:** O serviço `web` (Astro) deteta o domínio principal no middleware e mostra a página pública em vez de um menu; o formulário é um POST HTML normal para a própria página, que reencaminha para a API Laravel com o segredo interno (sem JavaScript). O Laravel guarda `demo_requests` e `invitations`; o admin (Inertia/Vue) gere ambos; `/register` só abre com um token de convite válido.

**Tech Stack:** Laravel 12, Inertia 2 + Vue 3, PHPUnit; Astro 7 SSR (node), Tailwind 4 no `web`; Railway + Cloudflare.

**Spec:** `docs/superpowers/specs/2026-12-01-pagina-publica-e-convites-design.md` e a Figma spec https://www.figma.com/spec/LoZWjcFX4bSO8CInksXSkD (textos, cores, secções e campos exatos — copiar daí).

## Global Constraints

- Todo o texto visível em português de Portugal; textos da página pública copiados verbatim da Figma spec.
- Cores: verde `#173F35`, creme `#F5EBDA`, cartão `#FAF4EA`, carvão `#24231F`, terracota `#D97736` (texto carvão), terracota texto `#A9531C`, texto secundário `#5E5A52`. Títulos Bricolage Grotesque 700–800, texto Inter.
- Ícones em traço (estilo Lucide), nunca emoji; alvos de toque ≥ 44 px; contraste ≥ 4,5:1.
- Campos do formulário: nome, restaurante, email, telemóvel, cidade, nº de mesas (`ate_10`, `11_25`, `26_50`, `mais_50` → "Até 10", "11 a 25", "26 a 50", "Mais de 50"), mensagem (opcional, máx. 2000).
- Estados do pedido: `novo`, `contactado`, `convidado`, `recusado`.
- Convite: link único, uso único, válido 14 dias; o token só existe em claro no email (guardar `sha256`).
- 14 dias grátis mantêm-se e contam da criação do restaurante (já é assim em `CreateRestaurant`).
- Nada de números inventados; sem captcha visível (honeypot + limite por IP).
- Suite PHP completa verde antes de cada commit (`cd apps/api && php artisan test`).

## Review Focus

1. Link de convite expirado, já usado ou cancelado → página clara "Este convite já não é válido" com o contacto, nunca 500 nem o formulário de registo.
2. POST `/register` com um email diferente do convite (formulário adulterado) → a conta fica sempre com o email do convite.
3. Convidar um email que já tem conta → erro "Esta pessoa já tem conta na QMenu."; convidar de novo um email com convite pendente → o antigo é cancelado, fica só um válido.
4. Formulário da página pública com a API em baixo → mensagem "Não foi possível enviar…" e os dados preenchidos mantêm-se.
5. Domínio principal com `www.` ou porta (`www.qmenu.pt`, `localhost:4321`) → mostra a página pública; um subdomínio de restaurante continua a mostrar o menu.

---

### Task 1: Pedidos de apresentação na API

**Files:**
- Create: `apps/api/database/migrations/2026_12_03_000100_create_demo_requests.php`, `apps/api/app/Models/DemoRequest.php`, `apps/api/app/Http/Controllers/Api/Public/DemoRequestController.php`, `apps/api/app/Mail/DemoRequestReceived.php`
- Modify: `apps/api/routes/api.php`, `apps/api/app/Providers/AppServiceProvider.php` (limitador), `apps/api/config/qmenu.php`
- Test: `apps/api/tests/Feature/DemoRequestTest.php`

**Interfaces:**
- Produces: tabela `demo_requests` (id, name, restaurant, email, phone, city, tables, message nullable, status default `novo`, ip nullable, timestamps); `DemoRequest::STATUSES = ['novo','contactado','convidado','recusado']`, `DemoRequest::TABLES = ['ate_10'=>'Até 10','11_25'=>'11 a 25','26_50'=>'26 a 50','mais_50'=>'Mais de 50']`; `POST /api/public/v1/demo-requests` → 201 `{"ok":true}` | 422 `{"errors":{campo:[msg]}}` | 429; limitador `demo-requests`; `config('qmenu.public_url')` (env `QMENU_PUBLIC_URL`, default `https://qmenu.pt`).

- [ ] **Step 1: Write the failing tests** em `DemoRequestTest`:
  - `test_stores_a_request_and_emails_qmenu`: POST válido (email `' Ana@Tasca.PT '`, tables `11_25`) → 201; registo com email `ana@tasca.pt`, status `novo`; `Mail::assertQueued(DemoRequestReceived::class)` para `config('qmenu.support_email')`.
  - `test_validation_messages_are_portuguese`: POST vazio → 422 com `errors.name[0] = 'Indique o seu nome.'`, `errors.email[0] = 'Indique o seu email.'`, `errors.tables[0] = 'Escolha o número de mesas.'`; `tables=99` → `'Escolha o número de mesas.'`.
  - `test_honeypot_pretends_success_and_saves_nothing`: com `website='x'` → 201 e `DemoRequest::count() === 0`, nenhum email.
  - `test_rate_limited_per_client_ip`: 5 POSTs com `X-QMenu-Internal` válido e `X-QMenu-Client-IP: 1.2.3.4` → o 6.º dá 429 com `message = 'Muitos pedidos seguidos. Tente outra vez mais tarde.'`; um IP diferente ainda passa.
- [ ] **Step 2: Run** `php artisan test --filter=DemoRequestTest` → FAIL (rota inexistente).
- [ ] **Step 3: Implement.** Validação: name/restaurant/city `required|string|max:120`, email `required|email|max:255` (normalizado minúsculas/trim), phone `required|string|max:30|regex:/^[+\d\s()-]{9,}$/` (msg `'Indique um telemóvel válido.'`), tables `required|in:<chaves>`, message `nullable|string|max:2000`. Mensagens: `Indique o seu nome.`, `Indique o nome do restaurante.`, `Indique o seu email.`, `Indique um email válido.`, `Indique o seu telemóvel.`, `Indique a cidade.`, `Escolha o número de mesas.`, `A mensagem é demasiado longa.`. Limitador `demo-requests`: `Limit::perHour(5)` pelo IP do cliente com a mesma regra do `public-orders` (header só aceite com o segredo interno) — extrair essa regra para um helper privado `clientIp(Request)` partilhado. `DemoRequestReceived extends QMenuMail`: título `Novo pedido de apresentação: {restaurante}`, parágrafos com todos os campos (mesas pelo rótulo), botão `['Abrir pedidos', url('/admin/pedidos')]`; `->replyTo($email)`.
- [ ] **Step 4: Run** a suite → PASS.
- [ ] **Step 5: Commit** `feat(api): pedidos de apresentação da página pública`.

### Task 2: Convites e registo só por convite

**Files:**
- Create: `apps/api/database/migrations/2026_12_03_000200_create_invitations.php`, `apps/api/app/Models/Invitation.php`, `apps/api/app/Admin/Invitations.php`, `apps/api/app/Mail/InvitationMail.php`, `apps/api/app/Console/Commands/InviteCommand.php`, `apps/api/resources/js/pages/auth/InviteOnly.vue`
- Modify: `apps/api/app/Http/Controllers/Auth/RegisteredUserController.php`, `apps/api/resources/js/pages/auth/Register.vue`, `apps/api/resources/js/pages/auth/Login.vue`, `apps/api/app/Http/Middleware/HandleInertiaRequests.php` (partilhar `publicUrl`), `apps/api/routes/web.php` (o redirect `registo` mantém-se), `apps/api/tests/Feature/Auth/RegistrationTest.php`, `apps/api/tests/Feature/RegisterRestaurantTest.php` e outros testes que fazem POST `/register`, `tools/demo-check/registo.mjs`
- Test: `apps/api/tests/Feature/Auth/InvitationRegistrationTest.php`

**Interfaces:**
- Consumes: `DemoRequest` (Task 1), `AdminLog::record` (existente).
- Produces: tabela `invitations` (id, email, token_hash unique, expires_at, accepted_at nullable, cancelled_at nullable, invited_by FK users nullable, demo_request_id FK nullable, user_id FK nullable, timestamps); `Invitation::findValidByToken(string $token): ?Invitation`, `Invitation::isPending(): bool`, `Invitation::state(): string` (`pendente|aceite|expirado|cancelado`); `App\Admin\Invitations::send(User $admin, string $email, ?DemoRequest $from = null): Invitation` (valida, cancela pendentes do mesmo email, cria token `Str::random(48)`, envia `InvitationMail`, regista `invite.send`, põe o pedido em `convidado`), `::resend(User $admin, Invitation $inv): Invitation` (novo token e validade, regista `invite.resend`), `::cancel(User $admin, Invitation $inv): void` (regista `invite.cancel`); link `url('/register?convite='.$token)`.

- [ ] **Step 1: Write the failing tests** em `InvitationRegistrationTest`:
  - `test_register_without_invitation_shows_invite_only_page`: GET `/register` → Inertia `auth/InviteOnly` com prop `publicUrl = config('qmenu.public_url')`; POST `/register` sem convite → sessão com erro `convite = 'Precisa de um convite para criar conta.'` e nenhum utilizador criado.
  - `test_valid_invitation_opens_register_with_locked_email`: GET `/register?convite={token}` → `auth/Register` com `invitation.email = 'ana@tasca.pt'` e `invitation.token`.
  - `test_registration_uses_invitation_email_and_consumes_it`: POST com `convite`, `email='outro@x.pt'` → utilizador criado com `ana@tasca.pt`, redirect `/registo/restaurante`, convite `accepted_at` preenchido e `user_id` ligado; segundo POST com o mesmo token → erro `convite`.
  - `test_expired_or_cancelled_invitation_is_explained`: convite com `expires_at` no passado e outro cancelado → GET mostra `auth/InviteOnly` com `reason = 'Este convite já não é válido. Peça um novo à QMenu.'`.
  - `test_send_cancels_previous_pending_and_rejects_existing_accounts` (unidade de `Invitations::send`): duas chamadas para o mesmo email → 1 pendente, 1 cancelado, `Mail::assertQueued(InvitationMail::class, 2)`; email de um utilizador existente → `ValidationException` com `email = 'Esta pessoa já tem conta na QMenu.'`; chamada com `$from` → pedido fica `convidado`.
  - `test_invite_command_prints_link`: `php artisan qmenu:convite ana@tasca.pt` → exit 0, saída contém `/register?convite=`.
- [ ] **Step 2: Run** `php artisan test --filter=InvitationRegistrationTest` → FAIL.
- [ ] **Step 3: Implement.** `create()` valida o token e escolhe a página; `store()` exige `convite`, procura com `lockForUpdate` dentro da transação, ignora o email do pedido, marca aceite. `Register.vue`: campo email só de leitura com o email do convite, `convite` escondido; remover o link "Criar conta" do `Login.vue` e pôr "Ainda não é cliente? Peça uma apresentação" → `publicUrl + '/#pedir'`. `InviteOnly.vue` usa `AuthLayout` (título "A QMenu funciona por convite", texto "Para usar a QMenu, peça uma apresentação. Se fizer sentido para o seu restaurante, enviamos-lhe um convite.", botão para `publicUrl/#pedir`, link "Já tenho conta" → login; mostra `reason` quando existe). `InvitationMail`: título "O seu convite para a QMenu", parágrafos com validade (`14 dias`), botão `['Criar a minha conta', link]`. `InviteCommand` (`qmenu:convite {email}`): usa `Invitations::send` com o primeiro super admin como autor (ou `null`), imprime o link. Atualizar testes antigos que fazem POST `/register` para criarem um convite (helper `tests/Concerns/CreatesInvitations.php` com `inviteToken(string $email): string`). Atualizar `registo.mjs` para obter o link com `php artisan qmenu:convite` antes de abrir o registo.
- [ ] **Step 4: Run** a suite → PASS; `cd apps/api && npm run build` sem erros.
- [ ] **Step 5: Commit** `feat: registo só por convite`.

### Task 3: Admin — Pedidos de apresentação e Convites

**Files:**
- Create: `apps/api/app/Http/Controllers/Admin/DemoRequestsController.php`, `apps/api/app/Http/Controllers/Admin/InvitationsController.php`, `apps/api/resources/js/pages/admin/DemoRequests.vue`, `apps/api/resources/js/pages/admin/Invitations.vue`
- Modify: `apps/api/routes/web.php` (grupo admin), `apps/api/app/Admin/AdminLog.php` (rótulos), `apps/api/resources/js/layouts/AdminLayout.vue` (menu), `apps/api/app/Http/Controllers/Admin/RestaurantsController.php` (resumo: contador de pedidos novos)
- Test: `apps/api/tests/Feature/Admin/AdminDemoRequestsTest.php`

**Interfaces:**
- Consumes: `DemoRequest`, `Invitations::send/resend/cancel`, `Invitation::state()`.
- Produces: rotas admin `GET /admin/pedidos` (filtro `?estado=`), `POST /admin/pedidos/{demoRequest}/estado` `{status}`, `POST /admin/pedidos/{demoRequest}/convidar`, `GET /admin/convites`, `POST /admin/convites` `{email}`, `POST /admin/convites/{invitation}/reenviar`, `POST /admin/convites/{invitation}/cancelar`; rótulos `demo.status` "Mudou o estado de um pedido", `invite.send` "Convidou", `invite.resend` "Reenviou o convite a", `invite.cancel` "Cancelou o convite de".

- [ ] **Step 1: Write the failing tests**:
  - `test_lists_requests_newest_first_and_filters_by_status`: 3 pedidos → `admin/DemoRequests` com `requests.0` o mais recente, `counts.novo = 2`; `?estado=contactado` → só esse.
  - `test_changes_status_and_logs_it`: POST estado `contactado` → guardado, `AdminAction` `demo.status`; estado `x` → erro `status`.
  - `test_invites_from_a_request`: POST convidar → convite pendente para o email do pedido, pedido `convidado`, sessão `success = 'Convite enviado para ana@tasca.pt.'`.
  - `test_invitations_page_lists_states_and_actions_work`: `admin/Invitations` mostra `state` de cada convite; reenviar muda `token_hash` e `expires_at`; cancelar põe `cancelled_at`; reenviar um aceite → erro `action = 'Este convite já foi usado.'`.
  - `test_non_admins_get_404`: dono de restaurante em todas as rotas novas → 404.
- [ ] **Step 2: Run** `php artisan test --filter=AdminDemoRequestsTest` → FAIL.
- [ ] **Step 3: Implement.** Páginas no estilo das existentes (`Team.vue`, `AdminAction.vue` para ações com confirmação). Pedidos: tabela/cartões com nome, restaurante, cidade, mesas (rótulo), email (`mailto:`), telemóvel (`tel:`), mensagem, data, seletor de estado, botão "Convidar" (escondido se já `convidado` com convite pendente). Convites: formulário "Convidar por email" + lista com estado, validade, quem convidou, ações Reenviar/Cancelar. Menu: "Pedidos" (com contador de novos) e "Convites".
- [ ] **Step 4: Run** a suite → PASS; `npm run build`.
- [ ] **Step 5: Commit** `feat(admin): pedidos de apresentação e convites`.

### Task 4: Página pública em Astro

**Files:**
- Create: `apps/web/src/lib/landing.ts`, `apps/web/src/layouts/LandingLayout.astro`, `apps/web/src/components/landing/{Hero,HowItWorks,Benefits,Pricing,DemoForm,LandingFooter,PhoneMockup}.astro`, `apps/web/src/pages/privacidade.astro`, `apps/web/public/landing/` (logótipos verde e branco, fotos polvo/bacalhau/pato/restaurante, `og.png` a partir de `branding/logo/png`)
- Modify: `apps/web/src/middleware.ts`, `apps/web/src/pages/index.astro`, `apps/web/src/env.d.ts` (`locals.landing`), `apps/web/.env.example` (`QMENU_ROOT_DOMAIN`)
- Test: ensaio `tools/demo-check/landing.mjs` (Puppeteer, como os outros)

**Interfaces:**
- Consumes: `POST /api/public/v1/demo-requests` (Task 1), `forward()`-style headers de `lib/proxy.ts`.
- Produces: `isRootHost(host: string): boolean` (em `landing.ts`; compara `normalizeHost(host)` com `env('QMENU_ROOT_DOMAIN','qmenu.pt')`, aceitando também `localhost`/`127.0.0.1` sem subdomínio em desenvolvimento); `submitDemoRequest(form: FormData, request: Request, clientAddress: string): Promise<{ ok: true } | { ok: false; errors: Record<string,string>; message?: string }>`.

- [ ] **Step 1: Write the failing rehearsal** `tools/demo-check/landing.mjs` (servidores locais a correr, `WEB=http://localhost:4321`): abre `/` → título contém "QMenu", existe `h1` com "O menu, o pedido e a conta. Tudo a partir da mesa."; submete vazio (via `form.submit()` sem validação do browser) → aparece "Indique o seu nome." e o valor da cidade preenchido mantém-se; submete válido → aparece "Pedido recebido. Obrigado!" e o pedido existe na API (`php artisan tinker` conta `DemoRequest`); `/privacidade` → 200; `http://taberna.localhost:4321/` continua a mostrar o menu do restaurante da demo; largura 360 px sem scroll horizontal (`document.documentElement.scrollWidth <= 360`).
- [ ] **Step 2: Run** `node tools/demo-check/landing.mjs` → FAIL.
- [ ] **Step 3: Implement.** Middleware: se `isRootHost(host)` → `locals.landing = true`, sem `getSite`; `/m/*` no domínio principal → 404. `index.astro`: se `locals.landing`, trata `POST` (lê `FormData`, chama `submitDemoRequest`, 303 para `/?enviado=1#pedir` em sucesso; em erro re-renderiza com `errors` e valores) e mostra a página; senão o `MenuPage` atual. `submitDemoRequest`: honeypot `website` passa para a API; 422 → primeiro erro de cada campo; outros/timeout → `message = 'Não foi possível enviar o pedido. Tente outra vez daqui a pouco ou escreva para ajuda@qmenu.pt.'`. Secções e textos verbatim da Figma spec; telemóvel do destaque em HTML/CSS (`PhoneMockup`). `LandingLayout`: `<title>QMenu — Menu digital, pedidos à mesa e pagamento</title>`, meta description, Open Graph com `og.png`, fontes Google (Bricolage Grotesque, Inter), `lang="pt-PT"`. `privacidade.astro` (só no domínio principal; noutros 404): dados recolhidos, finalidade (contacto sobre a QMenu), conservação, contacto `ajuda@qmenu.pt`. Zero JavaScript no cliente.
- [ ] **Step 4: Run** `npm run build -w web` e `node tools/demo-check/landing.mjs` → PASS; ensaios existentes `npm start` (demo) e `node registo.mjs` continuam verdes.
- [ ] **Step 5: Commit** `feat(web): página pública em qmenu.pt`.

### Task 5: Domínios e produção

**Files:**
- Modify: variáveis na Railway (script `railway_vars.py` no scratchpad: `API = 'app.qmenu.pt'`, `QMENU_PUBLIC_URL=https://qmenu.pt`, `MAIL_FROM_ADDRESS` mantém-se até o Resend verificar o domínio), `QMENU_ROOT_DOMAIN=qmenu.pt` no `web`.

- [ ] **Step 1:** Railway: domínio `app.qmenu.pt` no serviço `api` (porta 8080), retirar `api.qmenu.pt`; dar ao utilizador os registos Cloudflare de `app` (CNAME + TXT `_railway-verify.app`). Confirmar `*.qmenu.pt` verificado.
- [ ] **Step 2:** `railway up` para `api`, `worker`, `scheduler`, `reverb` e `web`; esperar SUCCESS; migrações correm no arranque.
- [ ] **Step 3: Verify:** `https://qmenu.pt/` 200 com o `h1` da spec; `https://app.qmenu.pt/up` 200; `https://app.qmenu.pt/register` mostra "A QMenu funciona por convite"; `https://app.qmenu.pt/login` 200. Enviar um pedido de teste só com autorização do utilizador.
- [ ] **Step 4: Commit/push** do ramo `feat/deploy-railway`.
