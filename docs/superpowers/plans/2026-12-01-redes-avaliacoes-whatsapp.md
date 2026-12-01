# Redes sociais, avaliação no Google e WhatsApp — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** O menu público mostra Instagram/Facebook/TikTok e "Avalie-nos no Google"; ao ler o QR da mesa o cliente pode deixar o WhatsApp para promoções (consentimento explícito); o restaurante gere e exporta esses contactos no painel.

**Architecture:** Laravel guarda os campos novos do restaurante e a tabela `whatsapp_contacts`; a API pública expõe `social`, `google_review_url`, `whatsapp_optin` no Site e recebe o consentimento num endpoint que valida o token da mesa. O Astro desenha as redes nos dois modelos (Moderno, Minimal) e monta uma ilha Vue para o pedido de WhatsApp; o BillView mostra o pedido de avaliação depois de pagar.

**Tech Stack:** Laravel 12 + Inertia/Vue 3 (painel), PHPUnit; Astro 7 + Vue (menu público); ensaio Puppeteer em `tools/demo-check`.

**Spec:** `docs/superpowers/specs/2026-12-01-redes-avaliacoes-whatsapp-design.md` · protótipo https://claude.ai/artifact/EhXndEatJ6Mnw1pBEZRfek

## Global Constraints

- Textos em PT-PT no painel; menu público em PT e EN (`lib/i18n.ts`).
- Texto do consentimento (PT): `Aceito receber promoções de {restaurante} por WhatsApp. Pode cancelar quando quiser.` (EN): `I agree to receive promotions from {restaurant} on WhatsApp. I can cancel at any time.` O servidor gera e guarda o texto exato; a caixa vem desmarcada e é obrigatória.
- Pedido de WhatsApp só em `/m/{mesa}` com QR válido e `whatsapp_optin` ligado; uma vez por telemóvel (`localStorage` `qmenu:wa:{host}`), aceite ou recusado.
- Painéis novos só para `owner` e `manager` (403 para os outros papéis).
- Links do Google aceites: hosts `google.com`/`google.pt` (caminho com `/maps`), `maps.google.*`, `maps.app.goo.gl`, `goo.gl` (caminho `/maps`), `g.page`, `search.google.com` (caminho `/local/writereview`). Só `https`.
- Redes: guarda-se o nome de utilizador (sem `@`, sem URL), `[A-Za-z0-9._]{1,30}` (TikTok aceita também `-`? não: `[A-Za-z0-9._]`); aceita colar o link do perfil.
- Número: indicativo `+` 1–3 dígitos + número 6–14 dígitos; guarda-se E.164 (`+351912345678`). Um contacto por (restaurante, número): repetir reativa e atualiza a data e o texto.
- Exportação CSV só com contactos ativos: colunas `numero,aceitou_em,mesa,idioma`.
- Suite PHP verde antes de cada commit; testes que tocam transações também a correr contra PostgreSQL quando houver dúvida.

## Review Focus

1. Pedido de WhatsApp com token de mesa inválido/antigo, restaurante com `whatsapp_optin` desligado ou `consent` falso → recusado (422/404), nada guardado.
2. Número com espaços, parênteses ou `00351…` → normalizado igual; o mesmo número duas vezes não duplica e reativa um "cancelou".
3. Link do Google malicioso (`https://google.com.evil.pt/maps`, `javascript:`) → recusado no painel e nunca enviado para o site.
4. Cozinha (`kitchen`) a abrir/exportar Clientes WhatsApp → 403; contactos de outro restaurante nunca aparecem nem se exportam.
5. Menu sem redes nem Google → topo igual ao de hoje (nenhuma linha vazia); pedido de WhatsApp nunca bloqueia o menu nem o carrinho.

---

### Task 1: Redes e avaliações (dados + painel + API do site)

**Files:** Create `apps/api/database/migrations/2026_12_04_000100_social_whatsapp.php`, `app/Support/SocialLinks.php`, `app/Http/Controllers/Panel/SocialController.php`, `resources/js/pages/restaurant/Social.vue`; Modify `app/Models/Restaurant.php` (fillable/casts), `app/Http/Resources/Public/SiteResource.php`, `routes/web.php`, `resources/js/components/AppSidebar.vue`, `docs/api/public-v1.yaml` + `apps/web/src/lib/api-types.ts`; Test `tests/Feature/SocialSettingsTest.php`.

**Interfaces — Produces:** colunas `restaurants.tiktok` (string null), `restaurants.google_maps_url` (string 500 null), `restaurants.whatsapp_optin` (bool default false); `SocialLinks::handle(string $network, ?string $input): ?string` (lança `InvalidArgumentException` se inválido), `SocialLinks::googleMapsUrl(?string $url): ?string` (null se vazio; lança se não for do Google); rotas `GET/PUT /redes` (`social.edit`, `social.update`); Site: `restaurant.social = {instagram, facebook, tiktok}`, `restaurant.google_review_url`, `restaurant.whatsapp_optin`.

- [ ] Testes: guardar `@taberna` / `https://www.instagram.com/taberna/` → `taberna`; TikTok `https://www.tiktok.com/@taberna.lx` → `taberna.lx`; Google `https://maps.app.goo.gl/abc` aceite, `https://google.com.evil.pt/maps` e `javascript:alert(1)` recusados com `Indique um link do Google Maps.`; kitchen → 403; Site JSON tem os três campos.
- [ ] Ver falhar, implementar, ver passar, suite verde, commit `feat: redes sociais e link do Google no painel`.

### Task 2: Endpoint público de consentimento WhatsApp

**Files:** Create migration (mesma da Task 1, tabela `whatsapp_contacts`: id, restaurant_id FK cascade, phone 20, consent_text text, consented_at, unsubscribed_at null, table_label 8 null, locale 5, timestamps, unique(restaurant_id, phone)), `app/Models/WhatsappContact.php`, `app/Support/PhoneNumber.php`, `app/Http/Controllers/Api/Public/WhatsappController.php`; Modify `routes/api.php` (throttle `public-orders`); Test `tests/Feature/WhatsappConsentTest.php`.

**Interfaces — Produces:** `POST /api/public/v1/sites/{host}/whatsapp` body `{table:{label,token}, country:"+351", number:"912 345 678", consent:true, locale:"pt"}` → 201 `{ok:true}`; 422 `errors.number` `Indique um número de telemóvel válido.` / `errors.consent` `Tem de aceitar para receber promoções.`; 404 QR inválido; 409 `whatsapp_optin` desligado. `PhoneNumber::e164(string $country, string $number): ?string`.

- [ ] Testes do Review Focus 1 e 2; ver falhar, implementar, passar, commit `feat(api): consentimento de WhatsApp a partir do QR da mesa`.

### Task 3: Painel Clientes WhatsApp

**Files:** Create `app/Http/Controllers/Panel/WhatsappContactsController.php`, `resources/js/pages/restaurant/WhatsappContacts.vue`; Modify `routes/web.php`, `AppSidebar.vue`; Test `tests/Feature/WhatsappContactsPanelTest.php`.

**Interfaces:** `GET /clientes-whatsapp` (lista do restaurante atual, mais recentes primeiro, `counts.active/unsubscribed`), `GET /clientes-whatsapp/exportar` (CSV, só ativos, nome `clientes-whatsapp-{slug}-{data}.csv`), `POST /clientes-whatsapp/{contact}/cancelou`, `DELETE /clientes-whatsapp/{contact}`; contacto de outro restaurante → 404.

- [ ] Testes do Review Focus 4 + CSV com cabeçalho e só ativos; implementar; commit `feat(painel): clientes WhatsApp`.

### Task 4: Menu público (Astro)

**Files:** Create `apps/web/src/components/SocialRow.astro`, `components/WhatsappPrompt.vue`, `pages/api/whatsapp.ts`; Modify `templates/Moderno.astro`, `templates/Minimal.astro`, `components/MenuPage.astro`, `components/order/BillView.vue`, `lib/i18n.ts`, `components/SiteFooter.astro` (tirar o Instagram de lá); Test `tools/demo-check/redes.mjs`.

- [ ] Ensaio: na demo com redes + Google + optin, `/m/7?t=…` mostra ícones e botão Google, abre a folha do WhatsApp; "Quero receber" desativado até marcar; enviar → "Obrigado!" e contacto aparece no painel; recarregar não volta a pedir; `/` (sem mesa) não pede; restaurante sem redes → sem linha. Ver falhar, implementar, passar; ensaios `npm start` e `registo.mjs` verdes; commit `feat(web): redes, avaliação Google e pedido de WhatsApp`.

### Task 5: Produção

- [ ] Publicar `api`, `worker`, `scheduler`, `reverb`, `web`; correr `qmenu:demo-restaurante` não é preciso: preencher redes/Google/optin da Taberna pelo comando `qmenu:demo-restaurante` atualizado (Instagram e Facebook já existem; TikTok vazio; Google do exemplo não) — Ruling na execução. Verificar taberna.qmenu.pt.
