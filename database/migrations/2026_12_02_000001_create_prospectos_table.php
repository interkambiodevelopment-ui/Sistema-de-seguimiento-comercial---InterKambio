<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prospectos', function (Blueprint $table) {
            $table->id();
            $table->string('nombre');
            $table->string('empresa')->nullable();
            $table->string('telefono', 40)->nullable();
            $table->string('email')->nullable();
            $table->string('servicio', 40);              // App\Enums\Servicio
            $table->string('origen', 40)->default('otro'); // App\Enums\Origen
            $table->decimal('valor_estimado', 12, 2)->default(0);
            $table->string('estado', 30)->default('nuevo'); // App\Enums\Estado
            $table->text('notas')->nullable();
            $table->date('proximo_seguimiento')->nullable(); // NULL si está cerrada
            $table->string('motivo_perdida')->nullable();
            $table->foreignId('responsable_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('proximo_seguimiento');
            $table->index('estado');
            $table->index('email');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prospectos');
    }
};
