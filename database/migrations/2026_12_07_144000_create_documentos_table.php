<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('documentos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proyecto_id')->constrained('proyectos')->cascadeOnDelete();
            $table->string('archivo', 120);
            $table->string('ruta_relativa', 200)->unique();
            $table->string('titulo', 180)->nullable();
            $table->string('tipo', 24)->default('contexto');
            $table->json('tags')->nullable();
            $table->string('hash_sha256', 64);
            $table->unsignedInteger('tamano_bytes')->default(0);
            $table->unsignedInteger('total_lineas')->default(0);
            $table->timestamp('ultima_modificacion_at')->nullable();
            $table->longText('contenido_texto');
            $table->timestamps();

            $table->unique(['proyecto_id', 'archivo']);
            $table->index(['tipo', 'ultima_modificacion_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE documentos ALTER COLUMN tags TYPE jsonb USING tags::jsonb'
            );
            DB::statement(
                'CREATE INDEX documentos_tags_gin_idx ON documentos USING GIN (tags)'
            );
            DB::statement(
                "CREATE INDEX documentos_fts_gin_idx ON documentos USING GIN (to_tsvector('spanish', coalesce(titulo, '') || ' ' || contenido_texto))"
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('documentos');
    }
};
