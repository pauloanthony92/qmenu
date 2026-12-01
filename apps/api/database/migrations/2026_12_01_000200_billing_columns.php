<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->boolean('billing_exempt')->default(false); // restaurantes de demonstração
            // Dados de faturação da mensalidade (pedidos ao adicionar o cartão).
            $table->string('legal_name')->nullable();
            $table->string('billing_address')->nullable();
            $table->string('billing_postcode', 8)->nullable();
            $table->string('billing_city')->nullable();
            $table->string('billing_region')->nullable(); // continente | madeira | acores
            // Stripe Billing (conta da QMenu).
            $table->string('stripe_customer_id')->nullable();
            $table->string('stripe_subscription_id')->nullable();
            $table->string('subscription_status')->nullable(); // active | past_due | canceled
            $table->timestamp('paid_until')->nullable();
            $table->timestamp('past_due_since')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->timestamp('offline_at')->nullable();
            $table->json('billing_notices')->nullable(); // avisos já enviados (para não repetir)
        });
    }

    public function down(): void
    {
        Schema::table('restaurants', fn (Blueprint $table) => $table->dropColumn([
            'billing_exempt', 'legal_name', 'billing_address', 'billing_postcode', 'billing_city', 'billing_region',
            'stripe_customer_id', 'stripe_subscription_id', 'subscription_status', 'paid_until', 'past_due_since',
            'suspended_at', 'offline_at', 'billing_notices',
        ]));
    }
};
