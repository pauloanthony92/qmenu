<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Último intervalo de 30 s usado no código do telemóvel: o mesmo código não serve duas vezes.
        Schema::table('users', fn (Blueprint $table) => $table->unsignedBigInteger('two_factor_last_ts')->nullable());
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('two_factor_last_ts'));
    }
};
