<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A103 · Сбор данных продуктов (карты, пакеты, вклады, ставки) с проверкой человеком.
 *
 *   harvest_sources — откуда: файл обмена по адресу, таблица на странице банка, пакет в репозитории; страна, банк, расписание.
 *   harvests        — один сбор: пакет обмена (bundle), предпросмотр «было → стало» (dry-run движка обмена),
 *                     статус pending → applied | rejected. Применение пишет через DataExchange (source = parser).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('harvest_sources', function (Blueprint $t) {
            $t->id();
            $t->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('bank_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 160);
            $t->string('kind', 16)->default('bundle'); // bundle | table | file
            $t->string('url', 1000)->nullable();       // bundle/table — адрес; file — путь в database/data
            $t->string('entity', 40)->nullable();      // для table: сущность обмена строк (deposit_rates, cards…)
            $t->json('config')->nullable();            // table: selector, columns, constants; bundle: format
            $t->string('frequency', 16)->default('weekly'); // manual | daily | weekly
            $t->boolean('is_active')->default(true);
            $t->boolean('respect_robots')->default(true);
            $t->text('terms_note')->nullable();
            $t->timestamp('last_run_at')->nullable();
            $t->string('last_status', 16)->nullable(); // pending | unchanged | error | blocked
            $t->string('last_error', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('harvests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('harvest_source_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title', 200);
            $t->string('status', 16)->default('pending'); // pending | applied | rejected | failed
            $t->longText('bundle');                        // JSON пакета обмена
            $t->string('bundle_hash', 64)->index();        // тот же пакет второй раз не ставим в очередь
            $t->json('report')->nullable();                // предпросмотр: stats + строки с изменениями
            $t->json('source_urls')->nullable();
            $t->text('note')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->foreignId('import_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('harvests');
        Schema::dropIfExists('harvest_sources');
    }
};
