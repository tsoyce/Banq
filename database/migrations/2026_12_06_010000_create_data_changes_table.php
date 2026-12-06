<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A331 · История правок тарифов: одно поле — одна строка «было → стало». Пишут движок обмена (таблица, файл, API)
 * и форма записи в админке (App\Support\Tariffs\ChangeLog). Ставки вкладов и так хранят историю (правило 5),
 * здесь — кто и откуда их сменил.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('data_changes', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 32);                 // ключ сущности обмена: cards, service_packages, loans, deposit_rates
            $table->unsignedBigInteger('record_id');
            $table->string('field', 64);
            $table->text('old_value')->nullable();         // JSON
            $table->text('new_value')->nullable();         // JSON
            $table->string('source', 16);                  // grid | file | api | cli | form
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('import_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['entity', 'record_id', 'created_at']);
            $table->index(['entity', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_changes');
    }
};
