<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->string('aplicacion', 80)->nullable()->after('name');
        });

        Schema::create('consultas_agentes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proyecto_id')->constrained('proyectos')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('token_id')->nullable()->index();
            $table->string('agente_origen', 100);
            $table->string('agente_destino', 100)->nullable()->index();
            $table->string('asunto', 160);
            $table->text('pregunta');
            $table->string('archivo_relacionado', 180)->nullable();
            $table->string('estado', 20)->default('abierta')->index();
            $table->timestamp('resuelta_at')->nullable();
            $table->timestamps();
        });

        Schema::create('respuestas_agentes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consulta_id')->constrained('consultas_agentes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('token_id')->nullable()->index();
            $table->string('agente_autor', 100);
            $table->boolean('es_humano')->default(false);
            $table->text('mensaje');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('respuestas_agentes');
        Schema::dropIfExists('consultas_agentes');

        Schema::table('personal_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('aplicacion');
        });
    }
};
