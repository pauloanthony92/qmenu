<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Encomendas (levantar no restaurante) e reservas de mesa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $t) {
            $t->boolean('takeaway_enabled')->default(false);
            $t->string('takeaway_payment')->default('pickup'); // pickup | online
            $t->unsignedSmallInteger('takeaway_lead_minutes')->default(20);
            $t->boolean('reservations_enabled')->default(false);
            $t->unsignedTinyInteger('reservation_max_party')->default(8);
        });

        Schema::table('orders', function (Blueprint $t) {
            $t->string('kind')->default('local'); // local (mesa/balcão) | takeaway
            $t->string('customer_name', 80)->nullable();
            $t->string('customer_phone', 20)->nullable();
            $t->timestamp('pickup_at')->nullable();
            $t->boolean('pay_online')->default(false);
        });

        Schema::table('payments', function (Blueprint $t) {
            $t->foreignId('table_session_id')->nullable()->change();
            $t->foreignId('order_id')->nullable()->after('table_session_id')->constrained()->cascadeOnDelete();
        });

        Schema::create('reservations', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('restaurant_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('phone', 20);
            $t->string('email', 120)->nullable();
            $t->unsignedTinyInteger('party_size');
            $t->timestamp('starts_at');
            $t->string('note', 300)->nullable();
            $t->string('status')->default('pending'); // pending | confirmed | declined | cancelled
            $t->string('decline_reason', 200)->nullable();
            $t->string('locale', 5)->default('pt');
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['restaurant_id', 'status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reservations');
        Schema::table('payments', function (Blueprint $t) {
            $t->dropConstrainedForeignId('order_id');
        });
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['kind', 'customer_name', 'customer_phone', 'pickup_at', 'pay_online']));
        Schema::table('restaurants', fn (Blueprint $t) => $t->dropColumn(['takeaway_enabled', 'takeaway_payment', 'takeaway_lead_minutes', 'reservations_enabled', 'reservation_max_party']));
    }
};
