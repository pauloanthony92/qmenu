<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->string('tiktok')->nullable();
            $table->string('google_maps_url', 500)->nullable();
            $table->boolean('whatsapp_optin')->default(false);
        });

        // Clientes que aceitaram receber promoções do restaurante por WhatsApp (o restaurante é o responsável pelos dados).
        Schema::create('whatsapp_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $table->string('phone', 20);
            $table->text('consent_text');
            $table->timestamp('consented_at');
            $table->timestamp('unsubscribed_at')->nullable();
            $table->string('table_label', 8)->nullable();
            $table->string('locale', 5)->default('pt');
            $table->timestamps();
            $table->unique(['restaurant_id', 'phone']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_contacts');
        Schema::table('restaurants', function (Blueprint $table) {
            $table->dropColumn(['tiktok', 'google_maps_url', 'whatsapp_optin']);
        });
    }
};
