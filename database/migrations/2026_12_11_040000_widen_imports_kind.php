<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A372 · imports.kind — список сущностей пакета через запятую (A22). 32 знаков хватало одной сущности;
 * «banks,deposit_products,deposit_rates» (36) и пакет со страной (46) на MySQL падали «Data too long» (SQLite длину не проверяет).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('imports', fn (Blueprint $t) => $t->string('kind', 255)->default('deposits')->change());
    }

    public function down(): void
    {
        Schema::table('imports', fn (Blueprint $t) => $t->string('kind', 32)->default('deposits')->change());
    }
};
