# Registo guiado de restaurantes e mensalidade

**Data:** 1 dez 2026 · **Estado:** para aprovação (revisto pelo construtor)

## Intenção

Abrir a QMenu a restaurantes que não acompanhamos pessoalmente: um dono inscreve-se sozinho e chega ao menu publicado em menos de 30 minutos (meta da spec, secção 1), sem ajuda. Depois de 14 dias grátis, paga a mensalidade e recebe a fatura da QMenu. Hoje só se cria um restaurante por código (seeder).

## Objetivos

1. **Registo guiado** (spec 3.3), em forma mista:
   - **Assistente curto** de 3 ecrãs logo a seguir ao registo: (1) conta, (2) dados do restaurante, (3) horário. No fim cria o restaurante com um **menu de exemplo** para editar e abre o painel.
   - **Primeiros passos** no painel: uma lista com progresso ("3 de 6") que leva às páginas normais — Menu, Aparência, Mesas e QR, Pagamentos e faturação — e termina em **Publicar**.
2. **Peças do painel que faltam** e que os passos precisam: editor de categorias, editor de horário, página **Aparência** com pré-visualização, **Publicar/Despublicar**.
3. **Mensalidade:** 19 € + IVA (23 % → 23,37 €) por mês, um só plano, **14 dias grátis sem cartão**; cartão pedido no fim; fatura da QMenu emitida no **InvoiceXpress da QMenu**.

## Não-objetivos

- Planos múltiplos, plano anual, cupões, preços por tamanho.
- Convites para a equipa (o dono é a única pessoa no início; a conta de cozinha fica para outro trabalho).
- Domínio próprio do restaurante (fica o subdomínio `nome.qmenu.pt`).
- Novos templates (continuam Moderno e Minimal café).
- Moloni.
- Painel de administração da QMenu para gerir restaurantes (consulta-se pelo Stripe e pelo InvoiceXpress).

## Anti-objetivos (falha mesmo que "funcione")

- Um cliente do restaurante dá com uma página em branco ou de erro porque a mensalidade falhou.
- Cobrar sem fatura certificada, ou fatura sem o NIF do restaurante.
- O dono precisa de ajuda para publicar o primeiro menu.
- Formulários duplicados: o que se faz no assistente ou nos primeiros passos é o mesmo ecrã que se usa depois.
- Cobrar antes do fim dos 14 dias ou cobrar duas vezes o mesmo mês.

## Decisões do utilizador

- Registo com a abordagem **C (misto)**: assistente curto + primeiros passos no painel.
- **Mensalidade com 14 dias grátis**, **cartão só no fim**.
- **19 € + IVA**, um plano.
- Faturas da QMenu no **InvoiceXpress**.
- Sem pagamento: menu visível **30 dias** depois da suspensão; depois sai do ar (dados guardados).

## Como funciona — registo

### Assistente (3 ecrãs, em `/registo`)

1. **Conta:** nome, email, palavra-passe. Email confirmado por ligação (o painel funciona logo; o aviso "confirme o seu email" fica no topo até confirmar; publicar exige email confirmado).
2. **Restaurante:** nome; serve **à mesa** ou **ao balcão**; endereço `____.qmenu.pt` (sugerido a partir do nome, editável, verificado ao vivo: só letras, números e hífen, 3–30 caracteres, único, fora de uma lista reservada como `www`, `api`, `painel`, `admin`, `app`, `mail`); morada; telefone; **NIF** (validado com o dígito de controlo, como no checkout); idiomas (PT, ou PT e EN).
3. **Horário:** dias e horas por dia (até 2 períodos por dia, ex.: almoço e jantar); botões rápidos "Todos os dias 12–15 e 19–23" e "Todos os dias 8–20".

Ao terminar: cria o restaurante (por publicar), o dono como `owner`, 12 mesas se for à mesa, e um **menu de exemplo** conforme o tipo (à mesa: 2 categorias com 3 pratos; ao balcão: 2 categorias com 3 artigos), todos com preço e marcados como exemplo, para o dono substituir. Guarda `trial_ends_at = agora + 14 dias`. Abre os Primeiros passos.

Quem já tem conta e já pertence a um restaurante pode criar outro restaurante a partir do seletor de restaurante ("+ Novo restaurante" → ecrãs 2 e 3). Cada restaurante tem a sua mensalidade e o seu período grátis.

### Primeiros passos (painel)

Cartão no topo da Sala e página própria `/primeiros-passos`, até publicar:

| # | Passo | Conta como feito quando |
|---|---|---|
| 1 | Dados e horário | sempre (feito no assistente) |
| 2 | O seu menu | nenhum prato de exemplo por alterar ou apagar, e pelo menos 3 pratos com preço |
| 3 | Aparência | o dono abriu e guardou a Aparência pelo menos uma vez |
| 4 | Mesas e QR (só à mesa) | os cartões foram abertos para imprimir pelo menos uma vez |
| 5 | Pagamentos e faturação | opcional: pagamentos pela QMenu ligados **ou** o dono escolheu "Por agora, o cliente paga ao empregado" |
| 6 | Publicar | o site está publicado |

**Publicar** só fica ativo com email confirmado, passo 2 feito e horário com pelo menos um período. Antes de publicar, o site público responde 404 como hoje (`is_active = false`); o dono vê-o pela **pré-visualização** (abaixo). Despublicar existe nas definições do restaurante.

### Peças novas no painel

- **Categorias** no editor do menu: criar, renomear (PT/EN), reordenar, apagar (só vazias).
- **Horário** (`/horario`): o mesmo componente do ecrã 3 do assistente.
- **Aparência** (`/aparencia`): template (Moderno, Minimal café), cor principal e de destaque (com aviso de contraste usando `packages/ui/src/contrast.ts`), logótipo e capa (carregar imagem, como as fotos dos pratos), frase de apresentação PT/EN. **Pré-visualização ao vivo** ao lado: o site real num `iframe` de telemóvel, servido pelo Astro com um token de pré-visualização (funciona com o restaurante ainda por publicar; não aceita pedidos).

## Como funciona — mensalidade

- Fornecedor: **Stripe Billing** na conta da QMenu (não é o Stripe Connect dos restaurantes).
- Período grátis: contado pela QMenu (`trial_ends_at` no restaurante), **sem** criar nada no Stripe até o dono adicionar o cartão.
- **Página "Mensalidade"** (`/mensalidade`) no painel: estado (grátis até X / ativa / pagamento em falta / suspensa), preço "19 € + IVA por mês", botão **Adicionar cartão** → Stripe Checkout em modo subscrição, com o NIF e o nome fiscal do restaurante; se ainda estiver no período grátis, a primeira cobrança é no dia em que o período acaba (o Checkout recebe `trial_end`). Gerir cartão e cancelar pelo Portal de Cliente do Stripe.
- **Dados de faturação** pedidos na página Mensalidade, antes do Checkout (não no registo, para o registo continuar rápido): nome fiscal (ex.: "Silva & Filhos, Lda"), morada fiscal, código postal, localidade e região fiscal (Continente, Madeira, Açores). O NIF vem do registo e pode ser corrigido aqui. Estes dados vão para o cliente do Stripe e para a fatura.
- **IVA pela região fiscal:** Continente 23 %, Madeira 22 %, Açores 16 % (taxas numa configuração). O preço mostra-se "19 € + IVA" e o total com IVA ao lado; a cobrança no Stripe usa a taxa da região do restaurante.
- Avisos no painel **e por email ao dono**: dia 10 do período grátis ("Faltam 4 dias…"), último dia, pagamento falhado, suspensão e reativação. Em produção precisa de um serviço de email (hoje `MAIL_MAILER=log`); fica na configuração do deploy.
- Webhooks do Stripe atualizam o estado: subscrição criada/ativa, fatura paga, pagamento falhado, subscrição cancelada.
- **Fatura da QMenu:** em cada fatura do Stripe paga, a QMenu emite uma fatura-recibo no **seu** InvoiceXpress (19,00 € + 23 % IVA, NIF e nome do restaurante, descrição "QMenu — mensalidade de <mês>") e envia-a por email ao dono. Usa a integração InvoiceXpress que já existe, com as chaves da QMenu na configuração; novas tentativas como no `IssueInvoice`. Se falhar depois das tentativas, envia um email para o endereço da QMenu (`QMENU_BILLING_ALERT_EMAIL`) e regista no log; o restaurante vê "fatura em emissão". Lista das faturas na página Mensalidade.
- **Sem pagamento** (período grátis acabado sem cartão, ou pagamento falhado sem resolução 7 dias depois): o restaurante fica **suspenso**:
  - o **menu público continua visível** (nunca página em branco);
  - pedidos e pagamentos pela QMenu desligam-se (o menu fica só de leitura, como com os pedidos desligados hoje);
  - o painel mostra só a página Mensalidade para regularizar; ao pagar, tudo volta.
- **Cancelamento:** o restaurante continua ativo até ao fim do mês já pago e depois fica suspenso.
- **Suspenso há 30 dias sem regularizar** (ou cancelado e sem pagar há 30 dias): o site sai do ar; o endereço mostra "Este menu já não está disponível." Nada é apagado: menu, mesas e histórico ficam guardados e, se o dono pagar, o site volta tal como estava. Aviso por email ao dono 7 dias antes de sair do ar.
- Modo simulado (`QMENU_BILLING=fake`) para desenvolvimento, testes e demo, como os pagamentos; os restaurantes de demo (`qmenu:demo`) ficam isentos.

## Restrições

- PT de Portugal em todo o texto; EN no site público onde já existe.
- Preços da mensalidade sem IVA na página (empresas), com o total com IVA ao lado.
- NIF obrigatório no registo (é o que vai na fatura).
- Stripe e InvoiceXpress em modo de teste até validação com contas reais.
- Os 104 testes e o guião `tools/demo-check` continuam a passar.

## Abordagens consideradas (registo)

- **A. Só lista de primeiros passos no painel** — sem duplicar formulários, mas a entrada é pouco guiada.
- **B. Assistente de 6 passos em ecrã inteiro** — muito guiado, mas duplica os formulários do painel.
- **C. Misto (escolhida):** assistente curto para o que só se faz uma vez (conta, dados, horário) e primeiros passos que usam as páginas normais.

## Decisões tomadas pelo construtor (para rever)

- Um só restaurante por mensalidade; quem tem vários paga por cada um.
- Período grátis contado pela QMenu e não pelo Stripe, para não exigir o cartão.
- Suspensão 7 dias depois de um pagamento falhado (o Stripe tenta de novo nesse tempo).
- Email confirmado é obrigatório só para publicar, não para usar o painel.
- Menu de exemplo para editar em vez de começar vazio.
- 12 mesas criadas por omissão em restaurantes à mesa.
- Lista de subdomínios reservados.
- Isenção dos restaurantes de demo.
- Dados fiscais pedidos só ao adicionar o cartão; IVA pela região fiscal; avisos também por email; alerta por email à QMenu quando uma fatura própria falha.

## O que fica para o construtor

Nomes de tabelas, colunas e rotas; conteúdo exato do menu de exemplo; desenho visual dos ecrãs (seguindo o design do painel e a marca QMenu); divisão em dois planos (registo primeiro, mensalidade depois).
