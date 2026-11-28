<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A60 · Виджеты витрины: пункты меню (шапка, боковое) и блоки главной (верх, колонка, правая колонка).
 * Пока в зоне нет ни одной строки — витрина показывает набор по умолчанию (App\Widgets\WidgetRegistry::defaults).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('widgets', function (Blueprint $t) {
            $t->id();
            $t->string('area', 32);
            $t->string('type', 40);
            $t->string('title', 160)->nullable();
            $t->json('settings')->nullable();
            $t->unsignedInteger('sort')->default(0);
            $t->boolean('is_active')->default(true);
            $t->foreignId('country_id')->nullable()->constrained()->cascadeOnDelete(); // пусто — во всех странах
            $t->timestamps();
            $t->index(['area', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('widgets');
    }
};
