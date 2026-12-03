<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hora opcional del próximo seguimiento (acompaña a la fecha; sin fecha no hay hora).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prospectos', function (Blueprint $table) {
            $table->time('hora_seguimiento')->nullable()->after('proximo_seguimiento');
        });
        Schema::table('contactos', function (Blueprint $table) {
            $table->time('hora_seguimiento')->nullable()->after('proximo_seguimiento');
        });
    }

    public function down(): void
    {
        Schema::table('prospectos', fn (Blueprint $table) => $table->dropColumn('hora_seguimiento'));
        Schema::table('contactos', fn (Blueprint $table) => $table->dropColumn('hora_seguimiento'));
    }
};
