<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historial_estados', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospecto_id')->constrained('prospectos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('fecha');
            $table->string('estado_anterior', 30)->nullable(); // vacío al registrar
            $table->string('estado_nuevo', 30);
            $table->string('nota')->nullable();

            $table->index(['prospecto_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_estados');
    }
};
