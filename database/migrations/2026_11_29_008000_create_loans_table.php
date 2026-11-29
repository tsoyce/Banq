<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A80 · Раздел «Кредиты»: кредитные программы банков (потребительские, ипотека, авто, рефинансирование,
 * под залог; бизнесу — оборотные, инвестиционные, овердрафт). Страна — через bank_id, суммы — в валюте страны банка.
 * Условия — текущий снимок (как у карт): ставка «от … до», ГЭСВ «от … до», сумма и срок диапазонами;
 * изменения видны в журнале импорта «было → стало».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 24)->index();                     // LoanKind
            $table->string('audience', 16)->default('personal')->index(); // personal | business (CardAudience)
            $table->string('name');
            $table->string('slug', 160)->unique();
            $table->json('currencies')->nullable();
            // сумма и срок
            $table->decimal('amount_min', 16, 2)->nullable();
            $table->decimal('amount_max', 16, 2)->nullable();
            $table->unsignedSmallInteger('term_min')->nullable();    // мес.
            $table->unsignedSmallInteger('term_max')->nullable();    // мес.
            // цена денег
            $table->decimal('rate_from', 6, 2)->nullable();          // номинальная, % годовых
            $table->decimal('rate_to', 6, 2)->nullable();
            $table->decimal('effective_rate_from', 6, 2)->nullable(); // ГЭСВ / ПСК
            $table->decimal('effective_rate_to', 6, 2)->nullable();
            $table->decimal('issue_fee', 5, 2)->nullable();          // комиссия за выдачу, % суммы
            $table->string('fee_note')->nullable();                  // прочие комиссии словами
            // требования
            $table->decimal('down_payment', 5, 2)->nullable();       // первоначальный взнос от, %
            $table->string('collateral', 16)->default('none');       // none | optional | required
            $table->string('collateral_note')->nullable();           // что в залог
            $table->boolean('guarantor')->default(false);
            $table->boolean('income_proof')->default(true);          // нужна справка о доходе
            $table->unsignedTinyInteger('age_from')->nullable();
            $table->unsignedTinyInteger('age_to')->nullable();
            // погашение и выдача
            $table->string('repayment', 16)->default('annuity');     // annuity | differentiated | both
            $table->string('early_repayment')->nullable();           // «без комиссии», «через 6 мес.»
            $table->string('insurance')->nullable();
            $table->string('decision_time', 80)->nullable();          // «за 15 минут»
            $table->boolean('online')->default(true);                 // заявка и выдача онлайн
            $table->string('program')->nullable();                    // госпрограмма: «Отбасы», «7-20-25»…
            $table->json('features')->nullable();                     // ключи config('banq.loans.features')
            $table->text('description')->nullable();
            $table->json('conditions')->nullable();
            $table->string('color', 9)->nullable();
            $table->string('source_url')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->unsignedInteger('sort')->default(500);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loans');
    }
};
