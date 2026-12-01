# QMenu

Menus digitais, pedidos à mesa e pagamento para restaurantes.

## Estrutura

| Pasta | O que é |
|---|---|
| `apps/api` | Laravel 12: API, regras de negócio, base de dados, painel do restaurante (Vue 3 + Inertia) |
| `apps/web` | Astro (SSR): sites e menus públicos de cada restaurante, em `<slug>.qmenu.pt` ou domínio próprio |
| `packages/ui` | Tokens da marca (`tokens.css`), tema Tailwind v4 (`theme.css`), preset Tailwind v3 do painel e cálculo de contraste das cores dos restaurantes |
| `docs/api/public-v1.yaml` | Contrato da API pública (OpenAPI). Fonte dos tipos TypeScript do Astro |
| `docs/spec/qmenu-spec.md` | Spec do produto e decisões do MVP |
| `branding/` | Logótipo, símbolo, ícones e guia de marca |
| `design/` | Protótipos navegáveis do cliente e do painel |

## Correr localmente

Requisitos: PHP 8.2+, Composer, Node 22.23+.

```bash
# 1. API (porta 8000)
cd apps/api
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed      # cria a Taberna do Largo e a Pastelaria Aurora
php artisan storage:link
npm install && npm run build    # painel
php artisan serve --port=8000

# 2. Sites públicos (porta 4321), noutro terminal, a partir da raiz
npm install
cp apps/web/.env.example apps/web/.env   # QMENU_INTERNAL_SECRET igual ao do Laravel
npm run dev:web
```

Os restaurantes abrem em subdomínios de `localhost`, sem configurar DNS:

- http://taberna.localhost:4321/m/12: template Moderno, à mesa 12
- http://aurora.localhost:4321/?lang=en: template Minimal café, ao balcão, em inglês

Para os pedidos e o tempo real, corra também na API, cada um no seu terminal:

```bash
php artisan queue:work     # limpa a cache do site e envia os eventos de tempo real
php artisan reverb:start   # WebSockets (porta 8080); PUBLIC_REVERB_KEY no Astro = REVERB_APP_KEY do Laravel
php artisan schedule:work  # expira pagamentos abandonados e fecha contas saldadas (a cada 5 min)
```

Para pedir, a mesa precisa do QR com token. Os endereços das mesas saem de:

```bash
php artisan qmenu:mesas taberna            # lista os QR das mesas
php artisan qmenu:mesas taberna --rodar=12 # invalida o QR impresso da mesa 12
```

Na Pastelaria Aurora (balcão) pede-se diretamente em http://aurora.localhost:4321, dentro do horário.


## Antes de uma apresentação

A demonstração usa a Taberna do Largo (à mesa) e a Pastelaria Aurora (ao balcão), com pagamentos e faturas simulados.

1. Ligue tudo: `php artisan serve`, `php artisan queue:work`, `php artisan reverb:start` e `php artisan schedule:work` em `apps/api`, e o site em `apps/web` (`npm run build` e depois `node dist/server/entry.mjs`, ou `npm run dev`).
2. Reponha o estado da demonstração (só corre com `QMENU_PAYMENTS=fake` e `QMENU_INVOICING=fake`):

   ```bash
   cd apps/api && php artisan qmenu:demo
   ```

   Escreve os endereços do painel (`demo@qmenu.pt` / `qmenu-demo`; cozinha: `cozinha@qmenu.pt` / `qmenu-demo`), das mesas 7 e 12 e da Aurora. A Taberna fica com a mesa 3 em preparação, a mesa 5 pronta, a mesa 9 servida por pagar e a mesa 12 paga com fatura. **Corra-o no próprio dia da apresentação**: a Cozinha só mostra os pedidos do dia de serviço.
3. Ensaie o guião completo no Chrome (13 passos, dois telemóveis e o painel):

   ```bash
   cd tools/demo-check && npm install && npm start
   ```

   Cada passo sai com ✓ ou ✗ e o motivo; as capturas ficam em `tools/demo-check/capturas/`. Para outro Chrome: `CHROME_PATH=...`. O guião corre `qmenu:demo` no início e no fim deixa dados do ensaio: volte a correr `php artisan qmenu:demo` antes de apresentar.

## Registo de restaurantes

Um dono inscreve-se sozinho em `http://localhost:8000/register`:

1. **Conta** (nome, email, palavra-passe). Recebe um email para confirmar (em desenvolvimento, `MAIL_MAILER=log`: a ligação fica em `storage/logs/laravel.log`).
2. **Restaurante**: nome, à mesa ou ao balcão, endereço `nome.qmenu.pt` (verificado ao vivo), NIF, morada, idiomas.
3. **Horário**.

O restaurante nasce por publicar, com um menu de exemplo, 12 mesas (se for à mesa) e 14 dias grátis. O painel mostra os **Primeiros passos** (menu, aparência, mesas e QR, pagamentos) e o botão **Publicar**, que exige email confirmado, os pratos de exemplo substituídos (pelo menos 3 com preço) e horário. Antes de publicar, o site só abre com o endereço de pré-visualização (`?preview=…`, na página Aparência). Quem já tem conta cria outro restaurante no seletor de restaurante ("Novo restaurante"). Ensaio automático do registo completo (do zero ao menu publicado): `cd tools/demo-check && npm run registo`.

**Antes do deploy:** sem um serviço de email verdadeiro (`MAIL_MAILER` e `MAIL_FROM_ADDRESS`, por exemplo SMTP ou Resend), nenhum dono consegue confirmar o email e, portanto, publicar. O email de confirmação vai pela fila (`queue:work`). Para aceitar fotos de telemóvel, ponha `upload_max_filesize=10M` e `post_max_size=12M` no PHP; as imagens acima de 40 megapíxeis são recusadas com uma mensagem clara.

## Mensalidade

Cada restaurante tem 14 dias grátis sem cartão; depois paga 19 € + IVA por mês (IVA da região fiscal: Continente 23 %, Madeira 22 %, Açores 16 %). O dono gere tudo em **Mensalidade** no painel: dados de faturação, adicionar cartão (Stripe Checkout; a primeira cobrança só no fim do período grátis), gerir ou cancelar (Portal do Stripe) e ver as faturas.

- Cada fatura paga no Stripe gera uma fatura-recibo no **InvoiceXpress da QMenu**, enviada por email ao dono. Se falhar depois das tentativas, vai um alerta para `QMENU_BILLING_ALERT_EMAIL`.
- `php artisan qmenu:mensalidades` (a cada hora no `schedule:work`): avisos por email no dia 10 e no último dia; suspende quando o período grátis acaba sem cartão, 7 dias depois de um pagamento falhado, ou no fim do mês pago depois de cancelar.
- **Suspenso:** o menu continua visível, os pedidos e pagamentos pela QMenu desligam-se e o painel só abre a Mensalidade. **Ao fim de 30 dias suspenso**, o site sai do ar ("Este menu já não está disponível."), com aviso 7 dias antes. Nada é apagado: pagar reativa tudo.
- Os restaurantes de demonstração (Taberna e Aurora) estão isentos.

Configuração (`.env`): `QMENU_BILLING=fake` (simulado) ou `stripe`; `QMENU_BILLING_STRIPE_PRICE` (preço mensal de 19 € sem IVA), `QMENU_BILLING_TAX_CONTINENTE|MADEIRA|ACORES` (taxas de IVA criadas no Stripe), `QMENU_BILLING_WEBHOOK_SECRET` (endpoint `POST /api/stripe/billing-webhook` com `checkout.session.completed`, `invoice.paid`, `invoice.payment_failed`, `customer.subscription.deleted`), `QMENU_INVOICEXPRESS_ACCOUNT` e `QMENU_INVOICEXPRESS_KEY` (conta da QMenu) e `QMENU_BILLING_ALERT_EMAIL`.

## Admin QMenu (super admin)

Área `/admin` para acompanhar e gerir todos os restaurantes. Para qualquer outra pessoa responde 404.

- **Criar um super admin** (só por comando no servidor): `php artisan qmenu:admin email@exemplo.pt` (tirar: `--remover`). Entra-se em `/admin` com o email e a palavra-passe.
- **Código do telemóvel (segundo fator):** desligado por decisão do dono da QMenu. Para o voltar a exigir, `QMENU_ADMIN_2FA=true`: na primeira entrada liga-se uma app de autenticação (QR) e guardam-se 8 códigos de recuperação; depois, cada sessão pede o código.
- **Resumo:** restaurantes por estado (Grátis, Ativo, Pagamento em falta, Suspenso, Fora do ar, Suspenso/Fora do ar pela QMenu, Isento), novos nos últimos 7 dias, publicados e receita mensal indicativa (ativos e com pagamento em falta × 19 €).
- **Restaurantes:** pesquisa por nome, endereço ou NIF; filtros por estado e por site publicado; ficha com dados, equipa, mensalidade, faturas e histórico.
- **Ações** (cada uma fica no Registo de ações e avisa o dono ou a pessoa por email; motivo obrigatório nas que travam):
  - suspender / reativar (a cobrança no Stripe fica em pausa e retoma; um pagamento não levanta a suspensão);
  - tirar o site do ar / repor (também desliga a pré-visualização; o dono continua a usar o painel);
  - dar dias grátis (reativa quem foi suspenso por fim do período grátis; desativado se o dono já tem cartão);
  - isentar (cancela a subscrição no fim do mês pago) / retirar isenção;
  - marcar como emitida uma fatura da mensalidade que falhou (enviada ao dono);
  - bloquear / desbloquear o acesso de uma pessoa (não se bloqueiam super admins).
- Se o Stripe falhar numa ação, nada muda e aparece o erro. `QMENU_SUPPORT_EMAIL` é o contacto mostrado a quem foi suspenso ou bloqueado.
- Ensaio automático: `cd tools/demo-check && npm run registo && npm run admin`.

## Pagamentos e faturação

Em desenvolvimento, `QMENU_PAYMENTS=fake` e `QMENU_INVOICING=fake` (no `.env` da API) simulam o pagamento e a fatura:
o telemóvel mostra botões "Demo: simular confirmação/recusa" e as faturas saem como `FR SIM/…`, sem validade fiscal.

Para pagamentos reais (Stripe Connect):

1. `QMENU_PAYMENTS=stripe`, `STRIPE_KEY`, `STRIPE_SECRET` e `STRIPE_WEBHOOK_SECRET` no `.env` da API.
2. No Stripe, um webhook "Connected accounts" para `https://<api>/api/stripe/webhook` com `payment_intent.succeeded`,
   `payment_intent.payment_failed`, `payment_intent.canceled` e `account.updated`.
3. No painel, **Pagamentos e faturação › Ligar o Stripe**: o restaurante faz o registo no Stripe. Para MB WAY,
   a conta do restaurante precisa da capacidade MB WAY ativa.

Faturação real: `QMENU_INVOICING=live` e, no painel, ligar o InvoiceXpress (nome da conta e chave da API).
O conector do InvoiceXpress segue a documentação pública da API v2, mas **tem de ser validado numa conta de testes**
(nomes das taxas de IVA, arredondamentos e o campo do ATCUD). O Moloni ainda não está disponível.

## Contrato da API

O contrato em `docs/api/public-v1.yaml` é a fonte de verdade. Depois de o alterar:

```bash
npm run types:api   # regenera apps/web/src/lib/api-types.ts
```

## Testes

```bash
cd apps/api && php artisan test     # API pública, resolução de domínios, horários, cache
cd apps/web && npx astro check      # tipos do Astro
```

## Alojamento

Railway: serviços `api`, `worker`, `scheduler`, `reverb` (Laravel), `web` (Astro), PostgreSQL, Redis e um bucket S3. Detalhes na secção 14 da spec.
