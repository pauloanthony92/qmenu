<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            // Stripe Connect: cada restaurante tem a sua conta e recebe diretamente.
            $table->string('stripe_account_id')->nullable();
            $table->boolean('stripe_charges_enabled')->default(false);
            // Faturação certificada: o software do restaurante emite as faturas.
            $table->string('invoicing_provider')->nullable(); // invoicexpress | moloni
            $table->string('invoicing_account')->nullable();
            $table->text('invoicing_api_key')->nullable(); // cifrada (cast encrypted)
            $table->string('invoicing_doc_type')->default('invoice_receipt');
        });

        Schema::table('categories', function (Blueprint $table) {
            // Taxa de IVA dos pratos desta categoria (restauração: 13% ou 23%).
            $table->unsignedTinyInteger('vat_rate')->default(13);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_session_id')->constrained()->cascadeOnDelete();
            $table->string('split_mode'); // all | equal | items
            $table->json('units')->nullable(); // itens pagos (modo por itens)
            $table->unsignedInteger('amount_cents'); // parte da conta (com IVA)
            $table->unsignedInteger('tip_cents')->default(0); // fora da fatura
            $table->string('method'); // mbway | card | wallet
            $table->string('status')->default('pending'); // pending | succeeded | failed | cancelled
            $table->string('nif', 9)->nullable();
            $table->string('email')->nullable();
            $table->string('provider_intent_id')->nullable()->unique();
            $table->string('failure_reason')->nullable();
            $table->timestamp('paid_at')->nullable();
            // Fatura emitida pelo software de faturação do restaurante.
            $table->string('invoice_status')->default('not_requested'); // not_requested | pending | issued | failed
            $table->string('invoice_number')->nullable();
            $table->string('invoice_atcud')->nullable();
            $table->string('invoice_url')->nullable();
            $table->string('invoice_error')->nullable();
            $table->unsignedSmallInteger('invoice_attempts')->default(0);
            $table->timestamps();
            $table->index(['table_session_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
        Schema::table('categories', fn (Blueprint $t) => $t->dropColumn('vat_rate'));
        Schema::table('restaurants', fn (Blueprint $t) => $t->dropColumn([
            'stripe_account_id', 'stripe_charges_enabled', 'invoicing_provider', 'invoicing_account', 'invoicing_api_key', 'invoicing_doc_type',
        ]));
    }
};
