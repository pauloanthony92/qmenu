# Redes sociais, avaliação no Google e WhatsApp para promoções

Data: 2026-12-01 · Estado: aprovado na conversa ("1", "1", "avança")

## Porquê
Os restaurantes querem mais seguidores, mais avaliações no Google e uma lista de clientes a quem enviar promoções por WhatsApp.

## Abordagens
- WhatsApp: (1) a QMenu só recolhe e o restaurante envia pelo seu WhatsApp Business — **escolhida**; (2) a QMenu envia pela API oficial da Meta (verificação do negócio, modelos aprovados, custo por mensagem) — mais tarde, se pedirem.
- Google: (1) botão "Avalie-nos no Google" com o link do restaurante — **escolhida**; (2) mostrar a nota com estrelas via Google Places API (paga, regras de apresentação e cache) — fora.

## Painel: "Redes e avaliações" (dono e gerentes)
- Instagram, Facebook, TikTok (utilizador ou link; guarda-se o utilizador).
- Link do Google Maps do restaurante (validar que é do Google: google.com/maps, maps.app.goo.gl, g.page, goo.gl/maps, search.google.com/local/writereview).
- Interruptor "Pedir WhatsApp aos clientes" (desligado por defeito).

## Menu público
- Topo, junto ao nome: ícones das redes que existirem + botão "Avalie-nos no Google" (se houver link).
- Ecrã de pagamento concluído: "Gostou? Avalie-nos no Google" (se houver link).
- PT e EN.

## Pedido de WhatsApp
- Só ao abrir o menu pelo QR da mesa (/m/…) e com o interruptor ligado.
- Folha por baixo, sem bloquear o menu; aparece uma vez por telemóvel (aceite ou recusado), guardado no browser.
- Campos: indicativo (+351 por defeito) + número; caixa de consentimento **desmarcada e obrigatória**: "Aceito receber promoções de {restaurante} por WhatsApp. Pode cancelar quando quiser."
- Guarda: restaurante, número normalizado (E.164), texto exato do consentimento, data, mesa, idioma. Um número por restaurante (repetir atualiza a data e reativa).
- Botões "Quero receber" / "Agora não".

## Painel: "Clientes WhatsApp" (dono e gerentes)
- Lista: número, data do consentimento, mesa, estado (ativo / cancelou).
- Exportar CSV (só ativos), "Marcar como cancelou", "Apagar".

## Fora de âmbito
Envio de mensagens pela QMenu, nota/estrelas do Google, outras redes além de Instagram/Facebook/TikTok.

## Ordem
Protótipo visual (artifact, a Figma está no limite do plano Starter) → aprovação → plano → código.
