<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A90 · Народный рейтинг для любой сущности: отзыв привязан к «предмету» (reviewable: bank | deposit | card | package | payment_system).
 * bank_id остаётся — банк предмета (у банка — он сам, у продукта — его банк, у платёжной системы — null): так рейтинг банка
 * собирает отзывы о банке и всех его продуктах. country_id — страна отзыва (банка или выбранная на витрине — для МПС).
 * Новые поля: оценки по критериям (criteria), плюсы/минусы, «рекомендую», как давно клиент, жалобы и метки модерации.
 * Старые отзывы: с deposit_product_id → предмет «вклад», остальные → «банк»; колонка deposit_product_id удаляется.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->string('reviewable_type', 20)->nullable()->after('user_id');
            $table->unsignedBigInteger('reviewable_id')->nullable()->after('reviewable_type');
            $table->foreignId('country_id')->nullable()->after('bank_id')->constrained()->nullOnDelete();
            $table->json('criteria')->nullable()->after('score');        // {критерий: 1–5}
            $table->text('pros')->nullable()->after('body');
            $table->text('cons')->nullable()->after('pros');
            $table->boolean('recommend')->nullable()->after('cons');     // рекомендую / не рекомендую / не сказал
            $table->string('usage', 8)->nullable()->after('recommend');  // как давно клиент: lt6m | 1y | 3y | 3y+
            $table->unsignedInteger('reports')->default(0)->after('helpful');
            $table->json('flags')->nullable()->after('reports');          // автоматические метки для модератора
            $table->boolean('edited_by_moderator')->default(false)->after('flags');
        });

        // Перенос: предмет — вклад (если был указан) или банк; страна — страна банка
        DB::table('reviews')->whereNotNull('deposit_product_id')->update(['reviewable_type' => 'deposit', 'reviewable_id' => DB::raw('deposit_product_id')]);
        DB::table('reviews')->whereNull('reviewable_type')->update(['reviewable_type' => 'bank', 'reviewable_id' => DB::raw('bank_id')]);
        foreach (DB::table('banks')->whereNotNull('country_id')->pluck('country_id', 'id') as $bank => $country) {
            DB::table('reviews')->where('bank_id', $bank)->update(['country_id' => $country]);
        }

        Schema::table('reviews', function (Blueprint $table) {
            // новый уникальный ключ начинается с user_id — MySQL держит на нём внешний ключ, старый можно удалить
            $table->unique(['user_id', 'reviewable_type', 'reviewable_id'], 'reviews_user_target_unique');
            $table->index(['reviewable_type', 'reviewable_id', 'status'], 'reviews_target_status_index');
            $table->index(['country_id', 'status']);
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'bank_id']);
            $table->dropConstrainedForeignId('deposit_product_id');
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->unsignedBigInteger('bank_id')->nullable()->change();
        });

        // Жалобы читателей на опубликованные отзывы — одна от пользователя
        Schema::create('review_reports', function (Blueprint $table) {
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('reason', 20);    // spam | offensive | fake | personal | other
            $table->string('note', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->primary(['review_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_reports');
        Schema::table('reviews', function (Blueprint $table) {
            $table->foreignId('deposit_product_id')->nullable()->after('bank_id')->constrained()->nullOnDelete();
        });
        DB::table('reviews')->where('reviewable_type', 'deposit')->update(['deposit_product_id' => DB::raw('reviewable_id')]);
        DB::table('reviews')->whereNull('bank_id')->delete(); // отзывы без банка (о платёжных системах) старой схеме не подходят
        // в старой схеме — один отзыв на банк: оставляем отзыв о самом банке (или первый), отзывы о картах и пакетах сверх него — удаляются
        $seen = [];
        foreach (DB::table('reviews')->orderByRaw("case when reviewable_type = 'bank' then 0 else 1 end")->orderBy('id')->get(['id', 'user_id', 'bank_id']) as $r) {
            $key = $r->user_id.':'.$r->bank_id;
            isset($seen[$key]) ? DB::table('reviews')->where('id', $r->id)->delete() : $seen[$key] = true;
        }
        Schema::table('reviews', function (Blueprint $table) {
            $table->unique(['user_id', 'bank_id']);
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique('reviews_user_target_unique');
            $table->dropIndex('reviews_target_status_index');
            $table->dropForeign(['country_id']); // MySQL держит внешний ключ на индексе country_id+status — сначала ключ
        });
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropIndex(['country_id', 'status']);
            $table->dropColumn(['country_id', 'reviewable_type', 'reviewable_id', 'criteria', 'pros', 'cons', 'recommend', 'usage', 'reports', 'flags', 'edited_by_moderator']);
        });
    }
};
