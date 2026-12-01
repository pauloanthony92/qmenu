# Super admin da QMenu

**Data:** 1 dez 2026 · **Estado:** para aprovação (revisto pelo construtor)

## Intenção

Agora que os restaurantes se inscrevem sozinhos e pagam mensalidade, o dono da QMenu precisa de um sítio para **acompanhar o negócio** (quantos restaurantes há, quem paga) e **intervir** quando um restaurante ou uma pessoa tem de ser travada. Hoje não há visão global: o painel só mostra o restaurante de quem tem a sessão iniciada, e o único canal de administração é o email de alerta das faturas.

## Objetivos

1. **Resumo:** total de restaurantes e por estado da mensalidade (grátis, ativa, pagamento em falta, suspensa, fora do ar, isenta); novos esta semana; receita mensal recorrente; publicados vs. por publicar.
2. **Lista de restaurantes:** pesquisa por nome, endereço (`slug`) ou NIF; filtros por estado da mensalidade e publicado/por publicar; ordenar por data de registo. Cada linha: nome, endereço, dono (nome e email), data de registo, publicado, estado da mensalidade.
3. **Ficha do restaurante:** dados (morada, telefone, NIF, dados de faturação), equipa (pessoas e papéis), estado da mensalidade (fim do período grátis, pago até, suspenso desde), faturas da mensalidade, histórico de ações de admin.
4. **Ações sobre o restaurante:**
   - **Suspender** (mesmo efeito da falta de pagamento: menu visível, pedidos e pagamentos pela QMenu desligados, painel só com a Mensalidade) e **reativar**.
   - **Tirar o site do ar já** (ex.: conteúdo abusivo) e **voltar a pôr no ar**.
   - **Dar mais dias grátis** (prolonga `trial_ends_at`; só faz sentido sem subscrição ativa).
   - **Isentar da mensalidade** e retirar a isenção.
   - **Marcar fatura da mensalidade como emitida à mão** (número e, opcional, ATCUD e ligação), para as faturas que falharam.
5. **Ações sobre pessoas:** **bloquear acesso** (a conta deixa de conseguir entrar no painel; sessões abertas terminam) e **desbloquear**. Aplica-se à pessoa; o restaurante continua a funcionar com o resto da equipa.
6. **Registo de ações:** cada ação de admin guarda quem, quando, o quê, sobre quem e o motivo. Motivo obrigatório nas ações que travam (suspender, tirar do ar, bloquear). Visível na ficha e numa página própria.

## Não-objetivos

- Entrar no painel de um restaurante como se fosse o dono (impersonation).
- Editar menus, mesas ou aparência de restaurantes.
- Reembolsos e outras alterações no Stripe além das da secção "Cobrança no Stripe" (fazem-se no painel do Stripe).
- Apagar restaurantes ou contas.
- Vários níveis de admin (só "super admin").

## Anti-objetivos (falha mesmo que "funcione")

- Alguém consegue tornar-se super admin pela aplicação (registo, perfil, pedido forjado).
- Um super admin entra sem o segundo fator.
- Uma ação de admin não fica registada, ou fica sem motivo quando é obrigatório.
- Suspender/tirar do ar pelo admin comporta-se de forma diferente da falta de pagamento (clientes veem página em branco, dados apagados).
- O pagamento seguinte de um restaurante suspenso **pelo admin** reativa-o sozinho (ver decisão abaixo).

## Abordagens consideradas

- **A. Área `/admin` dentro do painel atual (escolhida):** mesmo Laravel + Inertia/Vue, marca e deploy; ações reutilizam as regras da mensalidade. Mais trabalho nas listas feitas à medida.
- B. Pacote pronto (Filament): listas e filtros rápidos, mas outra tecnologia (Livewire), outro visual, dependência grande; ações com regras próprias feitas à mão na mesma.
- C. Aplicação separada (`admin.qmenu.pt`): isolamento máximo, mas duplica login, deploy e acesso à base de dados.

## Decisões do utilizador

- Âmbito: acompanhar quantos restaurantes há e quem paga, bloquear acesso, suspender e outras funcionalidades relevantes (as do objetivo 4–6, propostas e aceites).
- Bloquear acesso aplica-se **à pessoa**.
- Abordagem **A**.
- **Cobrança no Stripe:** suspender ou tirar do ar pelo admin **põe a cobrança em pausa**; reativar **retoma-a**; isentar **cancela a subscrição no fim do mês já pago**.

## Como funciona

### Acesso e segurança

- Coluna `users.is_super_admin` (por omissão falso), **fora** de `$fillable`/atribuição em massa; só se liga por comando no servidor: `php artisan qmenu:admin email@… [--remover]`.
- **Atualização (1 dez 2026, decisão do utilizador):** o segundo fator fica **desligado por omissão** (`QMENU_ADMIN_2FA=false`), também em produção; o código continua disponível para voltar a ligar.
- **Segundo fator (TOTP)** para super admins, quando ligado: na primeira entrada em `/admin`, configura com uma app de autenticação (QR + código de confirmação + códigos de recuperação). Depois, cada sessão pede o código antes de abrir `/admin`. Válido durante a sessão; expira com ela.
- Todas as rotas `/admin/*` exigem `is_super_admin` **e** segundo fator confirmado na sessão; para qualquer outra pessoa, 404 (não revela que existe).
- O super admin pode também ser dono de restaurantes; o painel normal não muda. Na barra lateral aparece "Admin QMenu" só para ele.

### Estados novos no restaurante (distintos dos da mensalidade)

- `admin_suspended_at` + motivo: suspensão pelo admin. Tem o mesmo efeito da suspensão da mensalidade (`acceptsOrders()` falso, painel só com Mensalidade e pedidos ao vivo, menu visível), mas **um pagamento não a levanta**; só "reativar" no admin.
- `admin_offline_at` + motivo: site fora do ar pelo admin (410 "Este menu já não está disponível."), mesmo efeito do `offline_at` da mensalidade, independente do pagamento.
- O dono de um restaurante suspenso pelo admin vê na Mensalidade: "Suspenso pela QMenu. Contacte-nos: <email de suporte>." (email de suporte em configuração).
- **Suspensão pelo admin não passa sozinha a "fora do ar"** ao fim de 30 dias: só uma ação explícita do admin tira o site do ar.
- **Site fora do ar pelo admin:** os pedidos param e a ligação de pré-visualização deixa de funcionar (o conteúdo não fica acessível); o dono **continua a usar o painel todo** para corrigir o que for preciso (a não ser que também esteja suspenso).
- **Dar mais dias grátis** a um restaurante sem subscrição: prolonga `trial_ends_at` a partir de hoje (ou do fim atual, se ainda no futuro) e, se estiver suspenso ou fora do ar **pela mensalidade**, reativa-o (limpa `suspended_at`, `offline_at`, avisos; limpa a cache do site). Com subscrição no Stripe, a ação está desativada ("O dono já tem cartão: gerir no Stripe").
- **Estado no resumo e nos filtros:** prioridade Isento → Fora do ar pela QMenu → Suspenso pela QMenu → estados da mensalidade (Fora do ar, Suspenso, Pagamento em falta, Ativo, Grátis). Cada restaurante conta num só estado.
- **Receita mensal:** restaurantes no estado Ativo (inclui cancelados até ao fim do mês pago) e Pagamento em falta, não isentos, × 19 € sem IVA.
- **Emails das ações do admin** (português, com o motivo e o email de suporte): ao dono quando suspende, tira do ar, reativa, volta a pôr no ar, dá dias grátis, isenta ou retira isenção; à pessoa quando a bloqueia ou desbloqueia.
- **Fatura marcada como emitida à mão:** passa a `issued` com número, ATCUD e ligação (opcionais exceto o número); aparece na página Mensalidade do dono e é-lhe enviada por email; uma tentativa automática ainda por correr não emite outra (o job já termina quando a fatura está emitida).

### Cobrança no Stripe durante as ações do admin

- **Suspender / tirar do ar** um restaurante com subscrição: pausa a cobrança no Stripe (`pause_collection` com `behavior=void`: o Stripe não cobra nem gera faturas a pagar). Sem subscrição: nada a fazer no Stripe.
- **Reativar / voltar a pôr no ar** (e não haver outra ação do admin ativa): retoma a cobrança (`pause_collection` vazio). O mês em curso não é cobrado retroativamente.
- **Isentar** um restaurante com subscrição: cancela no fim do período pago (`cancel_at_period_end`). **Retirar a isenção** não cria subscrição: o dono volta a adicionar cartão (o restaurante passa ao estado normal: se não tiver período grátis nem subscrição, a tarefa das mensalidades suspende-o como hoje).
- Se o Stripe falhar, a ação do admin **não** se aplica e aparece o erro (para nunca ficar suspenso a cobrar). No modo simulado (`QMENU_BILLING=fake`) as chamadas ao Stripe são registadas sem efeito.
- Enquanto houver suspensão ou saída do ar pelo admin, um `invoice.paid` que ainda chegue (ex.: cobrança já em curso) é registado e faturado normalmente, mas **não levanta** a ação do admin.
- Receita mensal e "a pagar" excluem restaurantes com suspensão ou saída do ar pelo admin.

### Bloqueio de pessoas

- `users.blocked_at` + motivo. Pessoa bloqueada: o login responde "Esta conta está bloqueada. Contacte a QMenu."; as sessões existentes terminam no pedido seguinte (middleware). Não pode bloquear-se a si próprio nem outro super admin.
- Se o bloqueado era o único dono de um restaurante, o restaurante continua a funcionar (pedidos e site); a ficha mostra o aviso "Este restaurante não tem dono com acesso".

### Receita mensal

Soma dos restaurantes com mensalidade ativa (não isentos, não suspensos), ao preço base sem IVA (19 € × n). Indicativo; o valor exato está no Stripe.

## Restrições

- Português de Portugal; marca QMenu; desktop primeiro (é uma ferramenta de escritório), mas utilizável no telemóvel.
- Paginação na lista (50 por página); pesquisa e filtros no servidor.
- Os testes e os ensaios (`tools/demo-check`: demo 13/13, registo 8/8) continuam a passar.

## Decisões tomadas pelo construtor (para rever)

- Super admin só por comando no servidor; TOTP obrigatório.
- Suspensão e saída do ar pelo admin são estados próprios, que o pagamento não levanta.
- 404 em `/admin` para quem não é super admin.
- Receita mensal = nº de restaurantes a pagar × 19 € (sem IVA), indicativa.
- Bloqueio termina as sessões abertas; não se pode bloquear super admins.
- Email de suporte (`QMENU_SUPPORT_EMAIL`) mostrado ao dono suspenso pela QMenu e às pessoas bloqueadas.
- Mais dias grátis reativa restaurantes suspensos pela mensalidade; desativado quando já há subscrição no Stripe.
- Suspensão pelo admin não passa sozinha a fora do ar; site fora do ar pelo admin deixa o painel do dono usável e desliga a pré-visualização.
- Estados do admin contados à parte no resumo; receita = Ativo + Pagamento em falta, × 19 €.
- Ações do admin avisam por email; fatura marcada à mão é enviada ao dono.

## O que fica para o construtor

Nomes de tabelas, rotas e componentes; biblioteca TOTP (preferir uma pequena e mantida); desenho visual das páginas (seguir o painel e a marca); se o registo de ações fica numa tabela própria (recomendado) ou noutro mecanismo.
