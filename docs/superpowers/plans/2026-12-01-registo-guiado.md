# Registo guiado de restaurantes — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Um dono inscreve-se sozinho (assistente de 3 ecrãs), recebe um restaurante com menu de exemplo e segue os Primeiros passos no painel até Publicar.

**Architecture:** Laravel cria o restaurante numa ação (`CreateRestaurant`) a partir do assistente; o painel ganha Categorias, Horário, Aparência (com pré-visualização do site real por token) e uma lista de Primeiros passos calculada no servidor (`OnboardingProgress`). Publicar = `restaurants.is_active` (o site público já só resolve restaurantes ativos).

**Tech Stack:** Laravel 12 + PHPUnit, Inertia 2 + Vue 3 (shadcn-vue, Tailwind 3), Astro 7 SSR.

**Spec:** `docs/superpowers/specs/2026-12-01-registo-e-mensalidade-design.md` (secções "Como funciona — registo"). A mensalidade é o plano `2026-12-01-mensalidade.md`; este plano só guarda `trial_ends_at`.

## Global Constraints

- Texto em português de Portugal; marca QMenu (cores `qm.*`, Bricolage Grotesque, Inter).
- Subdomínio: só `a-z`, `0-9` e `-`, 3–30 caracteres, sem hífen no início/fim, único, fora de `www, api, painel, admin, app, mail, demo, qmenu, static, cdn, status, ajuda, blog`.
- NIF obrigatório no registo, validado com `App\Support\Nif::valid`.
- Horário: até 2 períodos por dia; atalhos "Todos os dias 12–15 e 19–23" e "Todos os dias 8–20".
- `trial_ends_at = now() + 14 dias` ao criar o restaurante.
- Menu de exemplo: 2 categorias × 3 pratos com preço, `is_sample = true`. Restaurante à mesa: 12 mesas.
- Publicar exige: email confirmado, passo "O seu menu" feito, horário com ≥ 1 período.
- O painel funciona sem email confirmado (só Publicar o exige).
- Os testes existentes (104) e o guião `tools/demo-check` continuam a passar.

## Review Focus

1. Dois donos a escolher o mesmo subdomínio ao mesmo tempo: o segundo recebe "Este endereço já está ocupado." e não um erro 500 — teste na Task 2 (índice único + mensagem).
2. Um restaurante por publicar nunca aparece no site público, nem pela API sem token de pré-visualização válido — teste na Task 6.
3. Apagar uma categoria com pratos é recusado com mensagem clara; reordenar não mexe noutras categorias de outro restaurante — teste na Task 4.
4. Horário com período que passa da meia-noite (19:00–01:00) é aceite e o site diz aberto às 00:30 — teste na Task 3.
5. Quem não é dono/gerente não consegue publicar, mudar a aparência nem o horário — teste na Task 7.

---

### Task 1: Base de dados e criação do restaurante

**Files:**
- Create: `apps/api/database/migrations/2026_12_01_000100_onboarding_columns.php`
- Create: `apps/api/app/Actions/CreateRestaurant.php`
- Create: `apps/api/app/Support/SampleMenu.php`
- Create: `apps/api/app/Support/Subdomain.php`
- Modify: `apps/api/app/Models/Restaurant.php`, `apps/api/app/Models/Dish.php` (casts)
- Modify: `apps/api/routes/web.php` (retirar `verified` dos grupos do painel)
- Test: `apps/api/tests/Feature/CreateRestaurantTest.php`

**Interfaces:**
- Produces:
  - Colunas `restaurants`: `nif string(9) null`, `trial_ends_at timestamp null`, `appearance_saved_at timestamp null`, `qr_printed_at timestamp null`, `pay_at_waiter_chosen_at timestamp null`, `published_at timestamp null`. `dishes.is_sample boolean default false`. Índice único já existe em `restaurants.slug` (confirmar; criar se não existir).
  - `Subdomain::problem(string $slug, ?int $ignoreId = null): ?string` — `null` se válido e livre; senão a mensagem PT ("Use só letras, números e hífens (3 a 30).", "Este endereço está reservado.", "Este endereço já está ocupado.").
  - `Subdomain::suggest(string $name): string` (sem acentos, minúsculas, hífens).
  - `CreateRestaurant::handle(User $owner, array $data): Restaurant` com `$data = {name, service_mode: 'mesa'|'balcao', slug, address, phone, nif, locales: string[], hours: array<{weekday:int, opens:'HH:MM', closes:'HH:MM'}>}` — cria restaurante `is_active=false`, template `moderno` (mesa) ou `minimal` (balcão), cores QMenu (#173F35, #D97736), timezone `Europe/Lisbon`, `ordering_enabled=true`, `payment_methods=['mbway','card','wallet','waiter']`, `trial_ends_at`, pivot `owner`, horário, 12 mesas se mesa, `SampleMenu::seed($restaurant)`; põe-no como restaurante atual (`CurrentRestaurant::switchTo`).

- [ ] **Step 1: Testes** em `CreateRestaurantTest`:
  - `test_creates_an_unpublished_restaurant_with_sample_menu_tables_and_trial` — mesa: `is_active=false`, 12 mesas, 2 categorias, 6 pratos `is_sample`, `trial_ends_at` = agora+14d, dono `owner`, horário guardado.
  - `test_counter_restaurant_has_no_tables_and_minimal_template`.
  - `test_subdomain_rules` — `'ab'`, `'-taberna'`, `'Taberna!'` inválidos; `'www'` reservado; `'taberna'` ocupado (com a Taberna do seeder); `suggest('Café São João')` = `'cafe-sao-joao'`.
  - `test_panel_works_without_a_confirmed_email` — utilizador não verificado, dono de um restaurante, `GET /pedidos/sala` → 200.
- [ ] **Step 2:** Run `php artisan test --filter=CreateRestaurantTest`. Expected: FAIL.
- [ ] **Step 3:** Implementar migração, `Subdomain`, `SampleMenu::seed(Restaurant): void` (mesa: "Entradas" e "Pratos"; balcão: "Cafetaria" e "Pastelaria"; nomes PT/EN, preço, `is_sample=true`), `CreateRestaurant`; tirar `verified` dos grupos do painel em `routes/web.php`.
- [ ] **Step 4:** Run os testes e a suite. Expected: PASS.
- [ ] **Step 5:** Commit `feat: criar restaurante com menu de exemplo e período grátis`.

### Task 2: Assistente de registo (3 ecrãs)

**Files:**
- Modify: `apps/api/app/Http/Controllers/Auth/RegisteredUserController.php` (depois de criar a conta → `/registo/restaurante`)
- Create: `apps/api/app/Http/Controllers/Onboarding/RegisterRestaurantController.php`
- Modify: `apps/api/routes/web.php` (`GET /registo` → redirect para `register`; `GET /registo/restaurante`, `GET /registo/endereco?slug=`, `POST /registo/restaurante`)
- Modify: `apps/api/resources/js/pages/auth/Register.vue` (PT, passo 1 de 3)
- Create: `apps/api/resources/js/pages/onboarding/Restaurant.vue` (passos 2 e 3 no mesmo ecrã com navegação Seguinte/Voltar; envia tudo no fim)
- Create: `apps/api/resources/js/components/HoursEditor.vue`
- Test: `apps/api/tests/Feature/RegisterRestaurantTest.php`

**Interfaces:**
- Consumes: `CreateRestaurant::handle`, `Subdomain::problem/suggest`, `Nif::valid`.
- Produces: `HoursEditor.vue` — prop/`v-model`: `{weekday:number, opens:string, closes:string}[]`; usado também na Task 3. `GET /registo/endereco?slug=x` → `{ ok: boolean, message: string|null, suggestion?: string }`.

- [ ] **Step 1: Testes:**
  - `test_registering_leads_to_the_restaurant_step` — `POST /register` → redirect `/registo/restaurante`.
  - `test_submitting_the_restaurant_creates_it_and_opens_first_steps` — `POST /registo/restaurante` válido → redirect `/primeiros-passos`, restaurante criado.
  - `test_invalid_data_is_explained` — NIF `123456780` → erro `nif` "Este NIF não é válido. Confirme os 9 dígitos."; sem períodos → erro `hours` "Indique pelo menos um período de abertura."; `closes == opens` → erro.
  - `test_taken_subdomain_is_refused_even_if_checked_free_before` — dois `POST` com o mesmo slug → o segundo tem erro `slug` "Este endereço já está ocupado." (nunca 500: apanhar `UniqueConstraintViolationException`).
  - `test_address_check_endpoint` — `GET /registo/endereco?slug=taberna` → `ok:false`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar controlador e páginas. Passo 2: nome (sugere o subdomínio ao escrever, enquanto o dono não o mexer), à mesa/ao balcão, `____.qmenu.pt` com verificação ao vivo (debounce 400 ms), morada, telefone, NIF, idiomas. Passo 3: `HoursEditor` com os dois atalhos. Indicador "Passo N de 3".
- [ ] **Step 4:** Run testes, `npm run check`, `npm run build`. Expected: PASS, sem erros.
- [ ] **Step 5:** Commit `feat: assistente de registo do restaurante`.

### Task 3: Horário no painel

**Files:**
- Create: `apps/api/app/Http/Controllers/Panel/HoursController.php`, `apps/api/resources/js/pages/settings/Hours.vue`
- Modify: `routes/web.php` (`GET/PUT /horario`), `AppSidebar.vue` (entrada "Horário")
- Test: `apps/api/tests/Feature/HoursTest.php`

**Interfaces:** Consumes `HoursEditor.vue`. Guardar = substituir os períodos e `menu_version` sobe (trait `BumpsMenuVersion` ou `$restaurant->increment('menu_version')` + `PurgeSiteCache`).

- [ ] **Step 1: Testes:** `test_owner_replaces_the_hours_and_the_site_updates` (PUT → períodos novos, `PurgeSiteCache` despachado); `test_period_past_midnight_is_accepted` (19:00–01:00 → `OpeningStatus` aberto às 00:30 de sábado se o período é de sexta); `test_more_than_two_periods_a_day_is_refused`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar (validação partilhada com a Task 2 num `FormRequest` `HoursRequest`).
- [ ] **Step 4:** Run. Expected: PASS.
- [ ] **Step 5:** Commit `feat(painel): editar horário`.

### Task 4: Categorias no editor do menu

**Files:**
- Modify: `apps/api/app/Http/Controllers/Panel/MenuController.php`, `routes/web.php` (`POST /menu/categorias`, `PUT /menu/categorias/{category}`, `POST /menu/categorias/ordem`, `DELETE /menu/categorias/{category}`)
- Modify: `apps/api/resources/js/pages/menu/Index.vue` (criar, renomear PT/EN, subir/descer, apagar)
- Test: `apps/api/tests/Feature/MenuEditorTest.php`

- [ ] **Step 1: Testes:** `test_creates_and_renames_a_category`; `test_reorders_categories` (`ordem: [ids]` → `position` 0..n); `test_cannot_delete_a_category_with_dishes` → erro "Mova ou apague os pratos antes de apagar a categoria."; `test_cannot_touch_another_restaurants_category` → 404; cada alteração sobe `menu_version`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar (mesma regra de papéis do editor: dono/gerente).
- [ ] **Step 4:** Run, `npm run check`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(painel): categorias no editor do menu`.

### Task 5: Aparência

**Files:**
- Create: `apps/api/app/Http/Controllers/Panel/AppearanceController.php`, `apps/api/resources/js/pages/settings/Appearance.vue`
- Modify: `apps/api/app/Support/DishPhoto.php` → generalizar para `App\Support\ImageUpload::store(UploadedFile, int $restaurantId, string $kind): array` com `kind` `dish` (quadrado 960), `logo` (contido em 512, PNG/WebP com transparência), `cover` (16:9, 1600); `DishPhoto` passa a delegar
- Modify: `routes/web.php` (`GET/PUT /aparencia`, `POST /aparencia/logotipo`, `POST /aparencia/capa`), `AppSidebar.vue` ("Aparência")
- Test: `apps/api/tests/Feature/AppearanceTest.php`

**Interfaces:** Produces `appearance_saved_at` preenchido em cada `PUT`. Consumes `packages/ui/src/contrast.ts` no Vue para o aviso "Pouco contraste com o fundo: o texto pode ficar difícil de ler." (rácio < 4.5 contra `#F5EBDD`).

- [ ] **Step 1: Testes:** `test_saves_template_colours_and_tagline` (template ∈ `moderno, minimal`; cores `#RRGGBB`; `appearance_saved_at` preenchido; `menu_version` sobe); `test_uploads_logo_and_cover` (com `Storage::fake`, dimensões guardadas); `test_rejects_unknown_template_and_bad_colour`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar. Página: formulário à esquerda, pré-visualização à direita (Task 6 dá o URL; até lá, mostrar o URL público).
- [ ] **Step 4:** Run, `npm run check`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(painel): aparência do site`.

### Task 6: Pré-visualização do site por publicar

**Files:**
- Create: `apps/api/app/Support/PreviewToken.php`
- Modify: `apps/api/app/Support/TenantResolver.php` (`resolve(string $host, bool $includeUnpublished = false)`), `apps/api/app/Http/Controllers/Api/Public/SiteController.php` (aceita `?preview=`), `docs/api/public-v1.yaml` (+ `npm run types:api`)
- Modify: `apps/web/src/lib/site.ts` (`getSite(host, { preview?: string })` sem cache quando há preview), `apps/web/src/components/MenuPage.astro` + `pages/index.astro` (lê `?preview=`, desliga pedidos, mostra faixa "Pré-visualização — ainda não publicado")
- Modify: `apps/api/resources/js/pages/settings/Appearance.vue` (iframe 390×760 com `preview_url`, recarrega depois de guardar)
- Test: `apps/api/tests/Feature/PublicSiteTest.php`

**Interfaces:** Produces `PreviewToken::for(Restaurant): string` (HMAC de `id` + `slug` com `APP_KEY`, como `TableToken`) e `PreviewToken::valid(Restaurant, string): bool`; `Restaurant::previewUrl(): string` = `siteUrl().'?preview='.token`. A resposta do site com preview tem `preview: true` e `ordering_enabled: false`.

- [ ] **Step 1: Testes:** `test_unpublished_site_is_not_found_without_preview`; `test_preview_token_shows_the_unpublished_site_without_ordering`; `test_wrong_preview_token_is_not_found`; `test_preview_token_of_one_restaurant_does_not_open_another`.
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar API e Astro.
- [ ] **Step 4:** Run testes, `npx astro check`, `npm run build` (web). Expected: PASS.
- [ ] **Step 5:** Commit `feat: pré-visualizar o site antes de publicar`.

### Task 7: Primeiros passos e Publicar

**Files:**
- Create: `apps/api/app/Support/OnboardingProgress.php`, `apps/api/app/Http/Controllers/Panel/OnboardingController.php`, `apps/api/resources/js/pages/onboarding/FirstSteps.vue`, `apps/api/resources/js/components/FirstStepsCard.vue`
- Modify: `routes/web.php` (`GET /primeiros-passos`, `POST /publicar`, `POST /despublicar`, `POST /pagamentos/empregado`), `HandleInertiaRequests.php` (partilhar `onboarding: {done, total, published}` só quando por publicar), `orders/Floor.vue` (cartão no topo), `TablesController::print` (preenche `qr_printed_at`), `settings/Payments.vue` (botão "Por agora, o cliente paga ao empregado" → `pay_at_waiter_chosen_at`)
- Test: `apps/api/tests/Feature/OnboardingTest.php`

**Interfaces:** Produces `OnboardingProgress::for(Restaurant, User): array{steps: list<array{key:string, title:string, done:bool, href:string, optional:bool}>, done:int, total:int, can_publish:bool, blockers:list<string>}`. Passos e regras exatamente como na tabela do spec (passo 4 só em `mesa`; total 6 ou 5). `blockers` em PT: "Confirme o seu email.", "Substitua os pratos de exemplo e tenha pelo menos 3 pratos com preço.", "Indique o horário.".

- [ ] **Step 1: Testes:**
  - `test_new_restaurant_starts_with_one_step_done` (dados e horário).
  - `test_menu_step_needs_no_sample_dishes_and_three_priced_dishes`.
  - `test_each_step_is_marked_by_its_action` (guardar aparência; abrir impressão; ligar Stripe fake ou escolher empregado).
  - `test_publish_is_refused_with_the_reasons` (sem email confirmado → 422/erro com blockers).
  - `test_publishing_makes_the_site_public_and_stamps_published_at` (`GET /api/public/v1/sites/<slug>.qmenu.pt` → 200; `PurgeSiteCache` despachado).
  - `test_only_owner_or_manager_publishes` (staff → 403).
- [ ] **Step 2:** Run. Expected: FAIL.
- [ ] **Step 3:** Implementar. Cartão na Sala: "Primeiros passos · 3 de 6" com barra e ligação; desaparece depois de publicar. Página: lista com ✓, botão Publicar (desativado com os motivos por baixo), e ligação "Ver pré-visualização". Despublicar em Aparência ("Tirar o site do ar").
- [ ] **Step 4:** Run, `npm run check`, `npm run build`. Expected: PASS.
- [ ] **Step 5:** Commit `feat(painel): primeiros passos e publicar`.

### Task 8: Novo restaurante para quem já tem conta, e verificação final

**Files:**
- Modify: `apps/api/resources/js/components/RestaurantSwitcher.vue` (item "+ Novo restaurante" → `/registo/restaurante`; o seletor aparece também com 1 restaurante, para dar acesso a este item)
- Modify: `apps/api/resources/js/pages/restaurant/NoRestaurant.vue` (botão "Criar o meu restaurante")
- Modify: `apps/api/database/seeders/DemoRestaurantsSeeder.php` (restaurantes de demo com `published_at` e `trial_ends_at = null`)
- Modify: `README.md` (secção "Registo de restaurantes")
- Test: `apps/api/tests/Feature/RegisterRestaurantTest.php`

- [ ] **Step 1: Teste:** `test_existing_user_creates_a_second_restaurant` (dono da Taberna → `POST /registo/restaurante` → tem 2 restaurantes, o novo fica atual).
- [ ] **Step 2:** Run. Expected: FAIL ou PASS (se já coberto pela Task 2, registar no ledger e seguir).
- [ ] **Step 3:** Implementar as alterações de interface.
- [ ] **Step 4:** Run `php artisan test`, `npm run check`, `npx astro check`, e o guião (`tools/demo-check`, 13/13). Ensaio manual com puppeteer: registar "Café Teste" → 3 ecrãs → Primeiros passos → editar 3 pratos → Aparência → Publicar → abrir `http://cafe-teste.localhost:4321` (200). Expected: tudo verde.
- [ ] **Step 5:** Commit `feat: novo restaurante a partir do painel`.
