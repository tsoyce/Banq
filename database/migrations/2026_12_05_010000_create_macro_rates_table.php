<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A310 · Показатели центробанка страны: ключевая (базовая) ставка, инфляция, цель по инфляции.
 * Одна строка — значение показателя с даты. Новое значение — новая строка, прошлые не перезаписываются:
 * из них — изменение и история. Источник — центробанк (cron banq:macro-sync) или ручной ввод в админке.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('macro_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->cascadeOnDelete();
            $table->string('indicator', 32);                 // key_rate | inflation | inflation_target
            $table->decimal('value', 8, 3);                  // в процентах: 14.000
            $table->date('date');                            // ставка — с какой даты; инфляция — первый день месяца
            $table->boolean('monthly')->default(false);      // значение за месяц (инфляция г/г за октябрь)
            $table->string('source', 32);                    // cbr | nbrk | manual
            $table->string('note')->nullable();
            $table->timestamps();

            $table->unique(['country_id', 'indicator', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('macro_rates');
    }
};
