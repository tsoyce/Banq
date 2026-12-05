<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A285 · Плюшки: бизнес-залы (Priority Pass, LoungeKey, DragonPass…), страховки, fast track, консьерж.
 * Плюшка — отдельная сущность; где она есть — perk_links: карта, пакет, банк, платёжная система или уровень карты
 * с условиями («2 прохода в год», «безлимит»). country_id = null — программа для всех стран.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('perks', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 24)->index();                      // Perk::KINDS
            $table->string('name');
            $table->string('slug', 160)->unique();
            $table->string('provider')->nullable();                   // кто оператор программы
            $table->string('website')->nullable();
            $table->string('logo')->nullable();
            $table->string('summary', 300)->nullable();
            $table->text('description')->nullable();
            $table->json('highlights')->nullable();                   // короткие факты списком
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort')->default(500);
            $table->timestamps();
        });

        Schema::create('perk_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perk_id')->constrained()->cascadeOnDelete();
            $table->string('linkable_type', 32);
            $table->unsignedBigInteger('linkable_id');
            $table->string('terms')->nullable();                      // условия словами
            $table->unsignedSmallInteger('visits')->nullable();       // проходов в год; null — не считаем
            $table->boolean('is_unlimited')->default(false);
            $table->timestamps();
            $table->unique(['perk_id', 'linkable_type', 'linkable_id'], 'perk_links_unique');
            $table->index(['linkable_type', 'linkable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('perk_links');
        Schema::dropIfExists('perks');
    }
};
