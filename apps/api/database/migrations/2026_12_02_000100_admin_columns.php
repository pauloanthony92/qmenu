<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_super_admin')->default(false); // só por comando no servidor (qmenu:admin)
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->string('blocked_reason', 500)->nullable();
        });

        Schema::table('restaurants', function (Blueprint $table) {
            // Ações do super admin (independentes da mensalidade: um pagamento não as levanta).
            $table->timestamp('admin_suspended_at')->nullable();
            $table->string('admin_suspended_reason', 500)->nullable();
            $table->timestamp('admin_offline_at')->nullable();
            $table->string('admin_offline_reason', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['is_super_admin', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'blocked_at', 'blocked_reason']));
        Schema::table('restaurants', fn (Blueprint $table) => $table->dropColumn(['admin_suspended_at', 'admin_suspended_reason', 'admin_offline_at', 'admin_offline_reason']));
    }
};
