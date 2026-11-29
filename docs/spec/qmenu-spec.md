# QMenu — Spec de produto e design (MVP)

**Estado:** rascunho v0.1 · **Data:** 29 nov 2026 · **Âmbito:** menu digital + pedidos à mesa + pagamento

## 1. Objetivo

O cliente senta-se, lê o QR da mesa, vê o menu, faz o pedido e paga pelo telemóvel, sem instalar nada. O restaurante gere o menu, as mesas, os pedidos e a aparência do seu site a partir de um painel.

**Métricas de sucesso do MVP**

| **Métrica** | **Meta** |
|---|---|
| Tempo do scan até o menu estar visível (4G) | < 2 s |
| Pedidos feitos sem ajuda do empregado | > 80 % |
| Pagamentos concluídos sem erro | > 97 % |
| Restaurante publica o primeiro menu | < 30 min após registo |

## 2. Personas

| **Persona** | **Contexto** | **Precisa de** |
|---|---|---|
| Cliente à mesa | Telemóvel, uma mão, luz fraca, às vezes turista | Ler rápido, perceber alergénios, pedir e pagar sem conta |
| Empregado de sala | Tablet ou telemóvel, em movimento | Ver pedidos novos, chamadas de mesa, marcar como servido |
| Cozinha | Ecrã fixo, mãos ocupadas | Fila de pedidos clara, letra grande, um toque para avançar estado |
| Dono / gerente | Portátil, fora de horas | Editar menu e preços, configurar mesas, ver vendas, escolher template |

## 3. Fluxos principais

### 3.1 Cliente à mesa

1. Lê o QR da mesa → abre `taberna.qmenu.pt/m/12?t=<token>`.
2. Vê o menu com o nº da mesa no topo (idioma do telemóvel, com opção de trocar).
3. Abre um prato → foto, descrição, alergénios, extras/opções, quantidade, nota ("sem cebola").
4. Adiciona ao pedido → barra fixa em baixo com nº de itens e total.
5. Revê o pedido → envia para a cozinha.
6. Acompanha o estado: Recebido → Em preparação → A caminho → Servido.
7. Pode adicionar mais pedidos à mesma conta da mesa.
8. Pede a conta → escolhe dividir (total, partes iguais, por itens) → gorjeta opcional → NIF opcional → paga.
9. Recebe o recibo/fatura no ecrã e por email opcional.

**Regras**
- O token do QR identifica restaurante + mesa e é assinado pelo Laravel. Pode ser rodado pelo restaurante.
- Várias pessoas na mesma mesa partilham uma **conta de mesa** aberta. Cada telemóvel tem o seu carrinho, mas os pedidos enviados juntam-se na conta.
- O restaurante escolhe o modo: **pagar no fim** (padrão) ou **pagar ao pedir** (cafés, balcão).
- Fora de horas ou com a cozinha fechada: menu visível, pedidos desativados, mensagem com o horário.

### 3.2 Sala e cozinha

1. Pedido novo aparece em tempo real com som e nº da mesa.
2. Cozinha avança o estado com um toque (Em preparação → Pronto).
3. Sala marca Servido. Chamadas "Chamar empregado" aparecem numa fila própria.
4. Item esgotado → marcado no painel e desaparece de imediato do menu.

### 3.3 Restaurante (painel)

1. Registo → dados do restaurante → NIF → horário.
2. Criar menu: categorias, pratos, preços, fotos, alergénios, opções/extras, traduções.
3. Escolher template, logótipo, capa, cores, par de fontes → pré-visualização ao vivo.
4. Criar mesas → gerar e imprimir os cartões QR.
5. Ligar pagamentos (conta do fornecedor) e faturação.
6. Publicar.

## 4. Inventário de ecrãs

### 4.1 Público (Astro, mobile-first)

| **Ecrã** | **Estados a desenhar** |
|---|---|
| Página do restaurante (sem mesa) | Aberto / fechado · com e sem capa · com reservas |
| Menu à mesa | Carregar · normal · categoria vazia · item esgotado · pedidos desativados · offline |
| Detalhe do prato | Sem foto · com opções obrigatórias · com alergénios · erro de validação |
| Carrinho / rever pedido | Vazio · com itens · item ficou esgotado entretanto |
| Estado do pedido | Cada estado · vários pedidos na conta |
| Conta e divisão | Total · partes iguais · por itens · outro já pagou parte |
| Pagamento | Escolher método · MB WAY à espera de confirmação · falhou · sucesso |
| Recibo / fatura | Com e sem NIF · enviado por email |
| Chamar empregado | Enviado · já a caminho |
| Erros | QR inválido ou rodado · restaurante inativo · sem ligação |

### 4.2 Painel (Vue + Inertia, desktop-first, usável em tablet)

| **Área** | **Ecrãs** |
|---|---|
| Início | Resumo do dia: pedidos, vendas, mesas abertas |
| Pedidos ao vivo | Vista sala (por mesa) · vista cozinha (fila, letra grande) |
| Menu | Lista de categorias · editor de prato · opções/extras · traduções · esgotados |
| Mesas | Lista/planta simples · gerar e imprimir QR · rodar token |
| Aparência | Escolher template · logótipo, capa, cores, fontes · pré-visualização |
| Pagamentos e faturação | Ligar fornecedor · métodos ativos · série de faturação |
| Definições | Dados, horário, idiomas, domínio, equipa e permissões |
| Onboarding | Registo em passos com progresso |

## 5. Templates públicos

Todos usam **o mesmo contrato de dados**. Mudam layout, ritmo, tipografia e tokens.

| **Template** | **Para quem** | **Carácter** | **Fase** |
|---|---|---|---|
| Moderno | Restaurantes urbanos, brunch | Cartões com foto, tabs de categoria fixas | MVP |
| Minimal café | Cafés, pastelarias, balcão | Lista densa, sem fotos obrigatórias, modo "pagar ao pedir" | MVP |
| Tradicional | Tascas, marisqueiras | Lista tipo carta, preços alinhados, pouca foto | Fase 2 |
| Premium | Restaurantes de destaque | Fotografia grande, prato a prato | Fase 2 |
| Elegante | Fine dining, menus de degustação | Muito espaço, tipografia serifada, menus por momentos | Fase 2 |

**Fixo em todos:** nº da mesa, barra do pedido, alergénios, acesso à conta, chamar empregado, troca de idioma, componentes de pagamento.

**Personalizável pelo restaurante:** logótipo, nome, capa, cor principal, cor de destaque, par de fontes (lista fechada por template), modo claro/escuro.

## 6. Cores do restaurante e contraste

- O restaurante escolhe **cor principal** e **cor de destaque**. O sistema calcula as cores de texto sobre cada uma (claro ou escuro) para ter pelo menos 4,5:1.
- Se o destaque não tiver contraste suficiente com o fundo, o painel mostra um aviso e propõe um tom ajustado.
- Botões de pagamento e estados de erro usam cores do sistema, não as do restaurante.

## 7. Conteúdo e regras legais (Portugal / UE)

- **Alergénios:** os 14 do Reg. (UE) 1169/2011, com ícone + nome, nunca só ícone.
- **Preços:** com IVA incluído, em €, formato `14,50 €`.
- **Faturação (decidido a 29 nov 2026):** a QMenu integra-se com software de faturação certificado pela AT já existente no mercado (ex.: InvoiceXpress, Moloni, Vendus). O restaurante liga a sua conta no painel; cada pagamento envia os dados ao software, que emite a fatura-recibo (com ATCUD e QR code). A QMenu não emite faturas. Se o software falhar, o pedido de emissão fica em fila e o cliente recebe a fatura por email quando for emitida.
- **RGPD:** consentimento para analytics; email e NIF só quando o cliente os dá.
- **Livro de Reclamações:** link no rodapé da página do restaurante.

## 8. Pagamentos

| **Método** | **Notas de UX** |
|---|---|
| MB WAY | Pedir nº de telemóvel → ecrã "Confirme na app MB WAY" com contagem de 4 min |
| Cartão | Formulário do fornecedor (3-D Secure) |
| Apple Pay / Google Pay | Botão nativo quando disponível |
| Pagar ao balcão | Marca a conta como "a pagar no local" |

- Gorjeta opcional: 0 / 5 / 10 % / outro valor. Padrão 0.
- **Fornecedor (decidido a 29 nov 2026):** Stripe Connect no MVP. MB WAY nativa, cartões e Apple/Google Pay numa só integração; cada restaurante tem conta própria e recebe diretamente (a QMenu não guarda dinheiro). Uma gateway portuguesa (ifthenpay ou EuPago) fica como segundo conector para reduzir comissões.

## 9. Idiomas

PT por omissão e EN no lançamento (decidido a 29 nov 2026); ES e FR numa fase seguinte. O menu abre no idioma do telemóvel se estiver traduzido; senão PT. Textos da interface traduzidos pela QMenu; textos do menu pelo restaurante.

## 10. Acessibilidade

WCAG 2.2 AA. Alvos de toque ≥ 44 px. Texto do menu ≥ 16 px. Preços com algarismos tabulares. Nada depende só de cor (estados com texto). Funciona com leitor de ecrã e com zoom a 200 %.

## 11. Design system

Base na marca QMenu ([guia de marca](https://claude.ai/artifact/LzAkXq4V9Km5FKMetS18Lm)):

- Cores: Terracota `#D97736` (destaque), Verde profundo `#173F35` (principal), Creme `#F5EBDD` (fundo), Carvão `#24231F` (texto).
- Fontes: Bricolage Grotesque (títulos), Inter (texto e preços), JetBrains Mono (mesa, códigos).
- O painel usa sempre a marca QMenu. As páginas públicas usam a marca do restaurante com o template escolhido; a QMenu aparece só no rodapé.

**Componentes a criar no Figma:** botão, campo, seletor de quantidade, chip de alergénio, cartão de prato (3 variantes), tabs de categoria, barra do pedido, folha inferior (bottom sheet), passo de estado, linha de conta, seletor de método de pagamento, toast, badge de mesa, cartão de pedido (cozinha), navegação do painel, tabela, editor de prato.

## 12. Decisões em aberto

| **#** | **Decisão** | **Dono** |
|---|---|---|
| 1 | ~~Fornecedor de pagamentos~~ Decidido: Stripe Connect | Produto |
| 2 | ~~Faturação certificada~~ Decidido: integração com software certificado; primeiros conectores InvoiceXpress e Moloni | Produto |
| 3 | ~~Idiomas no lançamento~~ Decidido: PT e EN | Produto |
| 4 | ~~Alojamento~~ Decidido: Railway | Engenharia |
| 5 | Cozinha: ecrã próprio ou impressora de talões | Produto |

## 13. Ordem de trabalho no Figma

1. Fundações: tokens, tipografia, grelha mobile e desktop.
2. Componentes base.
3. Fluxo do cliente no template Moderno (todos os estados da secção 4.1).
4. Template Minimal café nos mesmos ecrãs.
5. Painel: pedidos ao vivo, editor de menu, aparência.
6. Onboarding e cartões QR para impressão.

## 14. Alojamento (Railway, decidido a 29 nov 2026)

| **Serviço Railway** | **Função** |
|---|---|
| `api` (Laravel) | API pública e privada, painel Vue + Inertia em `app.qmenu.pt` |
| `worker` (Laravel) | Filas: emissão de faturas, webhooks Stripe, imagens, purga de cache |
| `scheduler` (Laravel) | Tarefas agendadas: repetir faturas em fila, limpar contas de mesa |
| `reverb` (Laravel Reverb) | WebSockets: pedidos ao vivo, estado do pedido no telemóvel |
| `web` (Astro SSR, Node) | Sites e menus públicos em `*.qmenu.pt` (domínio wildcard) |
| PostgreSQL, Redis | Base de dados; cache, filas e sessões |
| Bucket (S3) | Fotos dos pratos e logótipos, em variantes WebP |

**Limites a ter em conta (docs Railway):**
- Domínios wildcard são suportados: `*.qmenu.pt` aponta para o serviço `web`.
- Domínios próprios dos restaurantes: o plano Pro tem 20 domínios por serviço por omissão (aumentável a pedido). Para escalar, gerir domínios pela API pública da Railway ou pôr Cloudflare for SaaS à frente.
- A CDN da Railway só se purga manualmente ou a cada deploy, sem purga por restaurante. Por isso a cache dos menus fica no Astro (Redis, chave por restaurante e versão do menu), invalidada por evento do Laravel; a CDN serve só ficheiros estáticos.
