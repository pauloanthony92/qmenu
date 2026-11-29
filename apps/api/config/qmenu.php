<?php

return [
    // Domínio raiz dos subdomínios dos restaurantes: taberna.qmenu.pt. Em desenvolvimento: localhost (taberna.localhost).
    'root_domain' => env('QMENU_ROOT_DOMAIN', 'qmenu.pt'),

    // URL pública de um restaurante sem domínio próprio. {slug} é substituído.
    'site_url_template' => env('QMENU_SITE_URL_TEMPLATE', 'https://{slug}.qmenu.pt'),

    // Serviço Astro (rede privada no Railway) para limpar a cache de um restaurante quando o menu muda.
    'web_internal_url' => env('QMENU_WEB_INTERNAL_URL'),
    'web_purge_secret' => env('QMENU_WEB_PURGE_SECRET'),
];
