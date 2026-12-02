<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contactos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospecto_id')->constrained('prospectos')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('fecha');
            $table->string('medio', 30);                    // App\Enums\Medio
            $table->text('resumen');
            $table->date('proximo_seguimiento')->nullable();
            $table->timestamps();

            $table->index(['prospecto_id', 'fecha']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contactos');
    }
};
