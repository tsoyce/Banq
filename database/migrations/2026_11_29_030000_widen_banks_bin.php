<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A243 · Рег. номер банка любой страны: БИН — 12 цифр, ОГРН — 13, у других стран длиннее. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banks', fn (Blueprint $t) => $t->string('bin', 20)->nullable()->change());
    }

    public function down(): void
    {
        Schema::table('banks', fn (Blueprint $t) => $t->string('bin', 12)->nullable()->change());
    }
};
