<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A246 · Материал физической карты: пластик, металл разных видов или свой (App\Support\Reference\CardMaterials). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cards', fn (Blueprint $t) => $t->string('material', 40)->nullable()->after('format'));
    }

    public function down(): void
    {
        Schema::table('cards', fn (Blueprint $t) => $t->dropColumn('material'));
    }
};
