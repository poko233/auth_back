<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Alcances (scopes) por API Key.
 *
 * NULL = sin restricción: la clave puede todo lo que pueda su dueño según sus
 * roles actuales (comportamiento previo, por eso las claves existentes no
 * cambian). Un arreglo restringe la clave a esos permisos; nunca los amplía.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_keys', function (Blueprint $table): void {
            $table->json('scopes')->nullable()->after('label');
        });
    }

    public function down(): void
    {
        Schema::table('api_keys', function (Blueprint $table): void {
            $table->dropColumn('scopes');
        });
    }
};
