<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A609–A611 · Уборка витрины. Ничего не удаляет: записи скрываются и возвращаются в админке (или откатом).
 *
 *  — плашка «beta»: сохранённое «включена» выключается (A610);
 *  — Узбекистан скрыт из выбора страны, адреса /uz/… ведут на те же разделы (A609);
 *  — безымянные вклады Казахстана («Срочный депозит» без срока и суммы — остаток первой таблицы Excel) скрыты там, где у банка
 *    есть вклады с названием; их адреса ведут на страницу банка. У банка без других вкладов остаются (A611);
 *  — забытые страницы старого сайта /ssylki, /price, /politics — в черновики (A611).
 */
return new class extends Migration
{
    private const SOURCE = 'cleanup-2026-12';

    private const NAMELESS = ['Срочный депозит', 'Несрочный депозит', 'Сберегательный депозит'];

    private const PAGES = ['ssylki', 'price', 'politics'];

    /** Разделы с адресом страны (App\Support\CountryUrl::SCOPED на день уборки). */
    private const SCOPED = ['', 'deposits', 'banks', 'cards', 'loans', 'packages', 'ratings', 'news', 'perks'];

    public function up(): void
    {
        DB::table('settings')->where('key', 'beta.enabled')->update(['value' => json_encode(false)]);

        if (DB::table('countries')->where('code', 'UZ')->where('is_active', true)->update(['is_active' => false, 'updated_at' => now()])) {
            foreach (self::SCOPED as $path) {
                $this->redirect('/uz'.($path === '' ? '' : '/'.$path), '/'.$path, 302);
            }
        }

        foreach ($this->nameless() as $d) {
            DB::table('deposit_products')->where('id', $d->id)->update(['is_active' => false, 'updated_at' => now()]);
            $this->redirect('/deposits/'.$d->slug, '/banks/'.$d->bank_slug, 301);
        }

        DB::table('posts')->where('type', 'page')->whereIn('slug', self::PAGES)->where('status', 'published')
            ->update(['status' => 'draft']);

        app(Settings::class)->flush();
    }

    public function down(): void
    {
        $rows = DB::table('redirects')->where('source', self::SOURCE);
        $slugs = (clone $rows)->where('from_path', 'like', '/deposits/%')->pluck('from_path')->map(fn ($p) => substr($p, strlen('/deposits/')));
        DB::table('deposit_products')->whereIn('slug', $slugs)->update(['is_active' => true]);
        if ((clone $rows)->where('from_path', '/uz')->exists()) {
            DB::table('countries')->where('code', 'UZ')->update(['is_active' => true]);
        }
        $rows->delete();
        DB::table('posts')->where('type', 'page')->whereIn('slug', self::PAGES)->whereNotNull('published_at')->update(['status' => 'published']);
        // плашку beta включают в админке, если она снова нужна
    }

    /** Безымянные вклады банков, у которых есть и другие открытые вклады с действующей ставкой. */
    private function nameless(): iterable
    {
        $country = DB::table('countries')->where('code', 'KZ')->value('id');
        $open = fn () => DB::table('deposit_products as p')->join('banks as b', 'b.id', '=', 'p.bank_id')
            ->where('b.country_id', $country)->where('p.is_active', true);
        $rated = fn ($q) => $q->from('deposit_rates as r')->whereColumn('r.deposit_product_id', 'p.id')->whereNull('r.valid_to');

        $nameless = $open()->whereIn('p.name', self::NAMELESS)->whereNull('p.min_amount')
            ->whereNotExists(fn ($q) => $rated($q)->where(fn ($w) => $w->whereNotNull('r.term_months')->orWhereNotNull('r.amount_from')))
            ->get(['p.id', 'p.slug', 'p.bank_id', 'b.slug as bank_slug']);
        $named = $open()->whereNotIn('p.id', $nameless->pluck('id'))->whereExists($rated)->pluck('p.bank_id')->flip();

        return $nameless->filter(fn ($d) => $named->has($d->bank_id));
    }

    /** Свой адрес, заведённый в админке раньше, не трогаем. */
    private function redirect(string $from, string $to, int $status): void
    {
        DB::table('redirects')->insertOrIgnore([
            'from_path' => $from, 'from_hash' => hash('sha256', $from), 'to_url' => $to, 'status' => $status,
            'source' => self::SOURCE, 'note' => 'A609–A611 · уборка витрины', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};
