<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Faturas da QMenu aos restaurantes (uma por fatura paga no Stripe).
        Schema::create('subscription_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('stripe_invoice_id')->unique(); // o Stripe pode repetir avisos: uma fatura só
            $table->timestamp('period_start');
            $table->unsignedInteger('net_cents');
            $table->unsignedTinyInteger('vat_rate');
            $table->unsignedInteger('vat_cents');
            $table->string('status')->default('pending'); // pending | issued | failed
            $table->string('number')->nullable();
            $table->string('atcud')->nullable();
            $table->string('url')->nullable();
            $table->string('error')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_invoices');
    }
};
