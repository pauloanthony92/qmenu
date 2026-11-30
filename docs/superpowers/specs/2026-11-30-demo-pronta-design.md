# QMenu pronta para apresentar ao primeiro restaurante

**Data:** 30 nov 2026 · **Estado:** para aprovação

## Intenção

Apresentar a QMenu ao primeiro restaurante usando o restaurante de exemplo (Taberna do Largo, e a Pastelaria Aurora para o balcão). A apresentação tem de correr sem surpresas: tudo o que o guião mostra funciona à primeira, sem passos escondidos. O deploy fica para depois; esta fase deixa tudo a funcionar localmente.

## Objetivos

1. **Guião da demo** escrito e **automatizado** (Chrome via puppeteer-core), corrido de ponta a ponta e guardado no repositório para correr antes de cada apresentação.
2. **Corrigir as falhas já encontradas** (lista abaixo) e **tudo o que o guião automático revelar**.
3. **Comando de reposição da demo** que deixa a Taberna e a Aurora num estado bonito para mostrar, sempre igual.

## Não-objetivos

- Deploy no Railway, domínio público, HTTPS.
- Stripe e InvoiceXpress reais; Moloni.
- Funcionalidades novas: chamar empregado, convites para a equipa, Aparência, onboarding, categorias no editor.
- Revisão completa do código para produção (fica para antes do deploy).
- Fotos novas para os pratos sem foto.

## Anti-objetivos (falha mesmo que "funcione")

- A demo só corre com passos manuais escondidos (limpar o browser, apagar a base de dados à mão, reiniciar serviços a meio).
- Pagamentos ou faturas simulados confundíveis com reais: as indicações "Demo" e "sem validade fiscal" ficam visíveis.
- Testes existentes partidos.

## O guião da demo

Cada passo é verificado pelo teste automático.

| # | Quem | O que acontece | O que tem de se ver |
|---|---|---|---|
| 1 | Restaurante | Entra no painel | Abre na Sala, com mesas no estado preparado pela reposição |
| 2 | Cliente | Lê o QR da mesa 7 | Menu da Taberna com "Mesa 7"; troca para EN e volta a PT |
| 3 | Cliente | Abre o polvo, escolhe legumes (+1,50 €), nota "sem alho", 2 unidades; junta um bacalhau; envia | Estado "Recebido" |
| 4 | Cozinha | Talão chega sem recarregar; "Começar", "Pronto" | Telemóvel passa a "Em preparação" e "A caminho" sozinho |
| 5 | Sala | "Servido" | Telemóvel mostra "Servido" |
| 6 | Cliente | Pedir a conta: partes iguais por 2, 10% de gorjeta, NIF 503504564, MB WAY, simular confirmação | Recibo com número, ATCUD, NIF; "Ainda faltam X da mesa" |
| 7 | 2.º cliente | Outro telemóvel lê o mesmo QR, abre a conta da mesa e paga o resto com cartão | "A conta desta mesa está paga"; a mesa 7 fica livre na Sala |
| 8 | Cliente | Volta a ler o QR da mesa 7 | Visita nova: sem pedidos nem conta antigos |
| 9 | Restaurante | Menu: marca o arroz de pato como disponível e o bacalhau como esgotado; muda um preço | O site público mostra as mudanças logo |
| 10 | Restaurante | Mesas e QR: imprimir cartões | Folha A4 com os QR; o QR lido abre a mesa certa |
| 11 | Restaurante | Pagamentos e faturação | Indica modo de demonstração |
| 12 | Restaurante | Troca para a Pastelaria Aurora no painel | Painel da Aurora |
| 13 | Cliente | Pede um galão na Aurora (balcão) | Número do pedido em destaque; aparece na Cozinha da Aurora |

## Falhas a corrigir (já encontradas)

1. **Estado da visita preso ao telemóvel.** O carrinho e os pedidos ficam guardados por mesa e não por visita. Quem volta à mesa vê pedidos e conta da visita anterior. → Guardar por conta de mesa; quando a conta da mesa fecha (ou já não existe), começar uma visita limpa.
2. **Nada expira sozinho** (não há tarefas agendadas).
   - Pagamento pendente abandonado fica "pendente" para sempre → passa a "cancelado" ao fim de 15 minutos.
   - Contas de mesa sem nada por pagar ficam abertas e a mesa aparece ocupada → fecham-se sozinhas (ver a regra abaixo).
   - Pedidos de dias anteriores ficam na Cozinha → a Cozinha e a Sala mostram só o dia de serviço atual.
3. **Painel preso num só restaurante** quando a pessoa pertence a vários → seletor de restaurante na barra lateral.
4. **Erros de tipos no painel** (`vue-tsc`, configuração herdada do starter kit) → corrigir e juntar `npm run check`.
5. **Taberna fechada à segunda-feira**: a demo falharia se fosse apresentada a uma segunda (ou fora de horas). → O comando de reposição põe a Taberna e a Aurora abertas todos os dias, 00:00–23:59, enquanto em modo de demonstração.

## Regra para fechar contas sozinhas

Uma tarefa agendada (a cada 5 minutos) fecha as contas de mesa abertas há mais de 30 minutos em que todos os pedidos estão servidos ou cancelados e **não há nada por pagar**. Contas com valor em falta nunca fecham sozinhas (é dinheiro do restaurante); continuam na Sala até alguém usar "Fechar conta".

## Comando de reposição: `php artisan qmenu:demo`

- Recria a Taberna e a Aurora com os dados de exemplo (sem tocar noutras contas), mesas 1–12 na Taberna, horário 00:00–23:59.
- Conta `demo@qmenu.pt` / `qmenu-demo`, dona dos dois restaurantes; e uma conta de cozinha `cozinha@qmenu.pt` / `qmenu-demo`.
- Estado inicial da Taberna: mesa 3 com pedido em preparação; mesa 5 com pedido pronto a servir; mesa 9 servida com conta por pagar; mesa 12 com conta paga e fatura emitida (fechada). Aurora com um pedido ao balcão em preparação.
- Esvazia a cache do Astro e escreve no ecrã os endereços: painel, QR das mesas 7 e 12, Aurora.
- Só corre com `QMENU_PAYMENTS=fake` e `QMENU_INVOICING=fake` (recusa-se em produção).

## O teste automático do guião

- `tools/demo-check/run.mjs` com puppeteer-core e o Chrome instalado; percorre os 13 passos com dois "telemóveis" (contextos separados) e o painel; tira uma captura por passo para `tools/demo-check/capturas/` (fora do git).
- Corre contra os servidores locais (`localhost:8000`, `*.localhost:4321`, Reverb `8080`, fila). Antes de começar, corre `qmenu:demo`.
- Termina com resumo: passo a passo, OK ou o que falhou e porquê; código de saída diferente de 0 se algo falhar.
- README: secção "Antes de uma apresentação" com os comandos.

## Abordagens consideradas

1. **Ensaiar a demo e corrigir o que falhar** (escolhida): guião automático de ponta a ponta + lista de falhas + reposição. Apanha o que o dono veria; pode deixar falhas fora do guião.
2. Revisão completa do código e corrigir tudo: apanha mais, demora mais, muitas correções invisíveis numa demo. Fica para antes do deploy.
3. Só a lista conhecida: rápido, mas é provável aparecer mais alguma falha a meio da apresentação.

## Decisões tomadas pelo construtor (para rever)

- Expirar pagamentos pendentes aos 15 minutos (o MB WAY dá 4; margem para o cartão com 3-D Secure).
- Fechar sozinhas só as contas sem valor em falta e paradas há 30 minutos.
- "Dia de serviço" = data no fuso do restaurante (já é assim nos pedidos); Cozinha e Sala filtram por ele.
- Horário 00:00–23:59 só na reposição da demo, não nos dados normais.
- Contas de demo novas em vez de reutilizar `test@example.com` (que fica para os testes).
- O teste automático vive em `tools/demo-check/` com as suas próprias dependências (puppeteer-core), fora dos workspaces da app.

## O que fica para o construtor

Estrutura interna do teste automático, nomes de jobs e comandos agendados, forma exata do seletor de restaurante (seguir o padrão do menu do utilizador no painel).
