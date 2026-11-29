<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Mesas com QR. Rodar o token (token_version + 1) invalida os QR antigos.
        Schema::create('tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('label', 8);
            $table->unsignedInteger('token_version')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['restaurant_id', 'label']);
        });

        // Conta de mesa: junta os pedidos de todas as pessoas sentadas à mesma mesa.
        Schema::create('table_sessions', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_id')->constrained()->cascadeOnDelete();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->index(['table_id', 'closed_at']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->ulid('public_id')->unique();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_session_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('table_id')->nullable()->constrained()->nullOnDelete();
            $table->date('service_date'); // dia de serviço no fuso do restaurante
            $table->unsignedInteger('number'); // nº do dia, mostrado ao balcão e na cozinha
            $table->string('status')->default('received');
            $table->string('locale', 5)->default('pt');
            $table->unsignedInteger('total_cents');
            $table->timestamp('placed_at');
            $table->timestamp('status_changed_at');
            $table->timestamps();
            $table->unique(['restaurant_id', 'service_date', 'number']);
            $table->index(['restaurant_id', 'status']);
        });

        // Os nomes e preços ficam copiados: mudar o menu depois não altera pedidos feitos.
        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dish_id')->nullable()->constrained()->nullOnDelete();
            $table->json('name');
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price_cents'); // preço do prato + extras das opções
            $table->json('options');
            $table->string('note', 140)->nullable();
            $table->unsignedInteger('line_total_cents');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('table_sessions');
        Schema::dropIfExists('tables');
    }
};
