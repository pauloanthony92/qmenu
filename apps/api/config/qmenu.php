<?php

return [
    // Domínio raiz dos subdomínios dos restaurantes: taberna.qmenu.pt. Em desenvolvimento: localhost (taberna.localhost).
    'root_domain' => env('QMENU_ROOT_DOMAIN', 'qmenu.pt'),

    // URL pública de um restaurante sem domínio próprio. {slug} é substituído.
    'site_url_template' => env('QMENU_SITE_URL_TEMPLATE', 'https://{slug}.qmenu.pt'),

    // stripe (produção) ou fake (desenvolvimento: pagamentos simulados no telemóvel).
    'payments' => env('QMENU_PAYMENTS', 'stripe'),

    // live (software do restaurante) ou fake (faturas simuladas, sem validade fiscal).
    'invoicing' => env('QMENU_INVOICING', 'live'),

    // Serviço Astro (rede privada no Railway) para limpar a cache de um restaurante quando o menu muda.
    'web_internal_url' => env('QMENU_WEB_INTERNAL_URL'),
    'internal_secret' => env('QMENU_INTERNAL_SECRET'),
];
