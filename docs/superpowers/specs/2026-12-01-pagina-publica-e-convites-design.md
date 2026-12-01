# Página pública, pedidos de apresentação e acesso por convite

Data: 2026-12-01 · Estado: aprovado na conversa ("1", "sim")

## Porquê
A QMenu deixa de ter registo livre. Quem quiser a app pede uma apresentação, para o Paulo perceber se faz sentido para o negócio antes de dar acesso. O domínio principal passa a ser a montra da QMenu.

## Domínios
- `qmenu.pt` (e `www.qmenu.pt`): página pública (serviço `web`, Astro).
- `app.qmenu.pt`: painel e admin (serviço `api`). Substitui `api.qmenu.pt`.
- `*.qmenu.pt`: menus dos restaurantes (serviço `web`), como hoje. `app` já é subdomínio reservado.

## Página pública (qmenu.pt)
Para donos de restaurantes; um único objetivo: pedir apresentação. PT-PT. Secções:
1. Topo: logótipo + botão "Pedir apresentação".
2. Destaque: menu digital, pedidos à mesa e pagamento; título, frase, botão, imagem do produto (telemóvel com menu).
3. Como funciona: cliente lê o QR → pede → paga à mesa; a cozinha recebe na hora.
4. Vantagens (3–4 cartões).
5. Preço: 19 € + IVA/mês.
6. Formulário "Pedir apresentação": nome, restaurante, email, telemóvel, cidade, nº de mesas, mensagem (opcional).
7. Rodapé: contacto, privacidade, "Entrar" → app.qmenu.pt (só clientes).
Sem registo nem login na página. Identidade visual da QMenu (verde #173F35, terracota, creme, logótipo existente).

## Polimento (1 dez 2026, aprovado)
- Destaque: três pontos curtos com visto terracota por baixo dos botões: "Sem instalar apps · MB WAY e cartão · Faturas certificadas".
- Preço: o valor fica num cartão verde ("Mensalidade") com o botão terracota "Pedir apresentação".
- Rodapé: frase "Menu digital, pedidos à mesa e pagamento para restaurantes em Portugal.", coluna QMenu (Como funciona, Preço, Pedir apresentação) e coluna Contacto (ajuda@qmenu.pt, Privacidade, Entrar (clientes)).
- Por atualizar na Figma spec (limite de chamadas do plano Starter atingido).

## Pedidos de apresentação
- Guardados na base de dados (API Laravel; o formulário Astro envia para um endpoint público com proteção anti-spam: honeypot + limite de pedidos por IP).
- Email de aviso para `QMENU_SUPPORT_EMAIL` (precisa do Resend com domínio verificado).
- Admin: nova página "Pedidos de apresentação" com lista e estados: novo, contactado, convidado, recusado. Ações: mudar estado, "Convidar".

## Acesso por convite (opção 1)
- `/register` deixa de ser público: só abre com um link de convite válido.
- No admin, "Convidar" (a partir de um pedido ou escrevendo um email) cria um convite e envia por email um link único, com validade (proposta: 14 dias), de uso único.
- O link abre o registo atual com o email preenchido e fixo; depois segue o assistente existente (restaurante, menu, publicar).
- Os 14 dias grátis mantêm-se e contam a partir da criação da conta (pressuposto; o Paulo pode alterar).
- Admin vê convites pendentes, pode reenviar ou cancelar. Fica no Registo de ações.

## Fora de âmbito
Agenda de marcação (Calendly), versão EN da página, blog.

## Ordem
Design primeiro (protótipo da página pública para aprovação), depois plano e código.
