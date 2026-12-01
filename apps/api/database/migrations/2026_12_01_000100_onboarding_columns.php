<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('restaurants', function (Blueprint $table) {
            $table->string('nif', 9)->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            // Primeiros passos: quando cada um foi feito.
            $table->timestamp('appearance_saved_at')->nullable();
            $table->timestamp('qr_printed_at')->nullable();
            $table->timestamp('pay_at_waiter_chosen_at')->nullable();
            $table->timestamp('published_at')->nullable();
        });

        Schema::table('dishes', function (Blueprint $table) {
            $table->boolean('is_sample')->default(false); // prato do menu de exemplo, por substituir
        });
    }

    public function down(): void
    {
        Schema::table('dishes', fn (Blueprint $table) => $table->dropColumn('is_sample'));
        Schema::table('restaurants', fn (Blueprint $table) => $table->dropColumn(['nif', 'trial_ends_at', 'appearance_saved_at', 'qr_printed_at', 'pay_at_waiter_chosen_at', 'published_at']));
    }
};
