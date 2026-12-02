<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Sala → Balcão → Cozinha: o balcão confirma os pedidos antes de a cozinha os ver (opção de cada restaurante).
        Schema::table('restaurants', function (Blueprint $table) {
            $table->boolean('confirm_orders')->default(false);
        });
        Schema::table('orders', function (Blueprint $table) {
            $table->string('rejection_reason', 200)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('rejection_reason'));
        Schema::table('restaurants', fn (Blueprint $table) => $table->dropColumn('confirm_orders'));
    }
};
