<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A280 · Авторские рейтинги: автор сам заводит рейтинг (цифровизация банков, лучшие карты для путешествий…),
 * задаёт критерии с весами и шкалу, ставит баллы. Предмет — любой вид из AuthorSubjects (банк, карта, вклад, кредит,
 * пакет, платёжная система, плюшка). country_id = null — рейтинг для всех стран.
 * Первым заведён черновик «Цифровизация банков» с критериями — автор правит их в админке.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('author_ratings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug', 160)->unique();
            $table->string('subject', 24)->default('bank');          // AuthorSubjects::TYPES
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->text('lead')->nullable();                         // подводка под заголовком
            $table->text('method')->nullable();                       // как оценивал
            $table->json('criteria')->nullable();                     // [{key, label, weight, hint}]
            $table->unsignedSmallInteger('scale')->default(10);       // максимум балла: 5, 10 или 100
            $table->string('status', 16)->default('draft');           // draft | published
            $table->timestamp('published_at')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort')->default(500);
            $table->timestamps();
        });

        Schema::create('author_rating_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('author_rating_id')->constrained()->cascadeOnDelete();
            $table->string('rateable_type', 32);
            $table->unsignedBigInteger('rateable_id');
            $table->json('scores')->nullable();                       // {criterion_key: балл}
            $table->decimal('total', 6, 2)->nullable();               // взвешенный итог в шкале рейтинга
            $table->text('verdict')->nullable();
            $table->json('pros')->nullable();
            $table->json('cons')->nullable();
            $table->timestamps();
            $table->unique(['author_rating_id', 'rateable_type', 'rateable_id'], 'are_unique');
            $table->index(['rateable_type', 'rateable_id']);
        });

        DB::table('author_ratings')->insert([
            'title' => 'Цифровизация банков', 'slug' => 'digital-banks', 'subject' => 'bank', 'scale' => 10, 'status' => 'draft', 'sort' => 10,
            'criteria' => json_encode([
                ['key' => 'app', 'label' => 'Мобильное приложение', 'weight' => 3, 'hint' => 'скорость, понятность, стабильность'],
                ['key' => 'web', 'label' => 'Интернет-банк', 'weight' => 2, 'hint' => 'что можно сделать с компьютера'],
                ['key' => 'onboarding', 'label' => 'Онлайн-открытие', 'weight' => 2, 'hint' => 'стать клиентом и открыть продукт без отделения'],
                ['key' => 'payments', 'label' => 'Платежи и переводы', 'weight' => 2, 'hint' => 'переводы по номеру, QR, за границу'],
                ['key' => 'support', 'label' => 'Поддержка в чате', 'weight' => 1, 'hint' => 'живой человек и скорость ответа'],
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('author_rating_entries');
        Schema::dropIfExists('author_ratings');
    }
};
