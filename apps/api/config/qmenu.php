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
    // Mensalidade da QMenu: 'fake' (simulada, desenvolvimento e demo) ou 'stripe' (Stripe Billing da QMenu).
    'billing' => [
        'driver' => env('QMENU_BILLING', 'stripe'),
        'price_cents' => 2999, // por mês, sem IVA (preço de lançamento; normal 39,99 €)
        'vat' => ['continente' => 23, 'madeira' => 22, 'acores' => 16],
        'stripe_price_id' => env('QMENU_BILLING_STRIPE_PRICE'), // preço mensal de 29,99 € (sem IVA)
        'stripe_tax_rates' => [ // taxas de IVA criadas no Stripe, por região
            'continente' => env('QMENU_BILLING_TAX_CONTINENTE'),
            'madeira' => env('QMENU_BILLING_TAX_MADEIRA'),
            'acores' => env('QMENU_BILLING_TAX_ACORES'),
        ],
        'stripe_webhook_secret' => env('QMENU_BILLING_WEBHOOK_SECRET'),
        'alert_email' => env('QMENU_BILLING_ALERT_EMAIL'),
        // Faturas da própria QMenu aos restaurantes.
        'invoicexpress_account' => env('QMENU_INVOICEXPRESS_ACCOUNT'),
        'invoicexpress_key' => env('QMENU_INVOICEXPRESS_KEY'),
    ],

    // Código do telemóvel (segundo fator) para entrar em /admin. Desligado por decisão do dono da QMenu.
    'admin_two_factor' => (bool) env('QMENU_ADMIN_2FA', false),

    // Contacto mostrado a quem foi suspenso ou bloqueado pela QMenu.
    // Página pública da QMenu (o formulário "Pedir apresentação").
    'public_url' => rtrim((string) env('QMENU_PUBLIC_URL', 'https://qmenu.pt'), '/'),

    'support_email' => env('QMENU_SUPPORT_EMAIL', 'ajuda@qmenu.pt'),

    'web_internal_url' => env('QMENU_WEB_INTERNAL_URL'),
    'internal_secret' => env('QMENU_INTERNAL_SECRET'),
];
