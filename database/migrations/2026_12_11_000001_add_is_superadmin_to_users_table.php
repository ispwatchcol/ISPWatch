<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `users.is_superadmin` existía en producción sin que ninguna migración la
 * creara (KAN-129): una base nueva, o la de las pruebas, nacía sin ella.
 *
 * Donde ya existe no se toca nada: en `public` tiene valores reales.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'is_superadmin')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_superadmin')->default(false);
        });
    }

    /**
     * Vacío a propósito: no hay forma de saber si la columna la creó esta
     * migración o ya estaba, y borrarla en producción perdería quién es
     * superadministrador.
     */
    public function down(): void
    {
    }
};
