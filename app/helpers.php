<?php

// A05 · Глобальные хелперы (подключены через composer.json → autoload.files).

use App\Models\Country;
use App\Support\CurrentCountry;
use App\Support\Settings;

if (! function_exists('settings')) {
    function settings(?string $key = null, mixed $default = null): mixed
    {
        $settings = app(Settings::class);

        return $key === null ? $settings : $settings->get($key, $default);
    }
}

if (! function_exists('login_url')) {
    /** A392 · Ссылка «Войти»: своя форма или сразу TSOY ID (тумблер «Сайт → Вход через TSOY ID»). */
    function login_url(?string $to = null): string
    {
        return \App\Support\Sso\SsoConfig::loginUrl($to);
    }
}

if (! function_exists('register_url')) {
    function register_url(?string $to = null): string
    {
        return \App\Support\Sso\SsoConfig::registerUrl($to);
    }
}

if (! function_exists('project_years')) {
    function project_years(): string
    {
        return app(Settings::class)->years();
    }
}

if (! function_exists('banq_version')) {
    /** A110 · Версия сайта — номер последнего выпуска в changelog/ (запасной — config banq.version). */
    function banq_version(): string
    {
        try {
            return \App\Support\Changelog::version() ?? (string) config('banq.version');
        } catch (\Throwable) {
            return (string) config('banq.version');
        }
    }
}

if (! function_exists('rate_format')) {
    function rate_format(float|string|null $rate): string
    {
        // A36 · всегда две цифры после запятой (DESIGN §3.3): «18,00%» рядом с «18,04%» — столбцы ровные
        return $rate === null ? '—' : number_format((float) $rate, 2, ',', ' ').'%';
    }
}

if (! function_exists('percent_format')) {
    /** A36 · Процент без лишних нулей — для кэшбэка, долей, мин. платежа: 10 → «10%», 1.5 → «1,5%». Ставки — rate_format(). */
    function percent_format(float|string|null $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',').'%';
    }
}

if (! function_exists('plural')) {
    /** A14 · Русское склонение по числу: plural(5, 'вклад', 'вклада', 'вкладов') → «вкладов». */
    function plural(int|float $n, string $one, string $few, string $many): string
    {
        $n = abs((int) $n) % 100;
        $d = $n % 10;

        return match (true) {
            $n > 10 && $n < 20 => $many,
            $d === 1 => $one,
            $d >= 2 && $d <= 4 => $few,
            default => $many,
        };
    }
}

if (! function_exists('score_format')) {
    /** A18 · Оценка рейтинга 0–5: 4.623 → «4,6». */
    function score_format(float|string|null $score, int $decimals = 1): string
    {
        return $score === null ? '—' : number_format((float) $score, $decimals, ',', '');
    }
}

if (! function_exists('money_format')) {
    /** A18 · Деньги по DESIGN §3.3: 1180394 → «1 180 394 ₸» (неразрывные пробелы). A21: знак по умолчанию — валюта текущей страны. */
    function money_format(float|int|string|null $v, ?string $sign = null): string
    {
        $sign ??= app(CurrentCountry::class)->symbol();

        return $v === null ? '—' : number_format((float) $v, 0, ',', "\u{202F}")."\u{00A0}".$sign;
    }
}

if (! function_exists('money_short')) {
    /** A80 · Крупные суммы коротко: 5 000 000 → «5 млн ₸», 750 000 → «750 тыс ₸», 1,5 млрд; до 10 000 — полностью. */
    function money_short(float|int|string|null $v, ?string $sign = null): string
    {
        if ($v === null) {
            return '—';
        }
        $v = (float) $v;
        $sign ??= app(CurrentCountry::class)->symbol();
        foreach ([[1e9, 'млрд'], [1e6, 'млн'], [1e4, 'тыс']] as [$base, $word]) {
            if (abs($v) >= $base) {
                $n = $v / ($base === 1e4 ? 1e3 : $base);
                $txt = $n >= 100 ? number_format($n, 0, ',', "\u{202F}") : preg_replace('/,0$/', '', number_format($n, 1, ',', "\u{202F}"));

                return $txt."\u{00A0}".$word."\u{00A0}".$sign;
            }
        }

        return money_format($v, $sign);
    }
}

if (! function_exists('country')) {
    /** A21 · Текущая страна витрины (App\Models\Country) или null, пока стран нет. */
    function country(): ?Country
    {
        return app(CurrentCountry::class)->get();
    }
}

if (! function_exists('currency_symbol')) {
    /** A21 · Знак валюты: основная валюта текущей страны → её знак (₸, сум), прочие — $, €, ₽, ¥ или код. */
    function currency_symbol(?string $code = null): string
    {
        $country = country();
        if ($code === null || ($country && strtoupper($code) === $country->currency)) {
            return $country?->symbol() ?? '₸';
        }

        return ['USD' => '$', 'EUR' => '€', 'RUB' => '₽', 'CNY' => '¥', 'KZT' => '₸', 'GBP' => '£'][strtoupper($code)] ?? strtoupper($code);
    }
}

if (! function_exists('slug')) {
    /**
     * A187 · Адрес из названия по русской транслитерации: «Халық Банк» → halyq-bank, «Щит» → schit
     * (Str::slug по умолчанию пишет х → x, ж → z, щ → shh). Для всех новых адресов в админке, импорте и обмене данными.
     */
    function slug(?string $text, string $separator = '-'): string
    {
        return \Illuminate\Support\Str::slug((string) $text, $separator, 'ru');
    }
}

if (! function_exists('local_img')) {
    /** A595 · Картинка с чужого сайта → своя копия, если уже сделана (App\Support\Media\RemoteCopies). */
    function local_img(?string $url): ?string
    {
        return app(App\Support\Media\RemoteCopies::class)->src($url);
    }
}

if (! function_exists('img_attrs')) {
    /**
     * A568 · srcset/sizes/width/height для своей картинки (WebP-копии App\Support\Media\ImageVariants):
     * <img src="{{ $url }}" {{ img_attrs($url, '(min-width: 1024px) 720px, 100vw') }}>. Нет копий — пусто.
     * width/height — только по просьбе ($dims): в сетках (.avatar — grid) размер из атрибута раздувает ячейку.
     */
    function img_attrs(?string $src, string $sizes, bool $dims = false): Illuminate\Support\HtmlString
    {
        $out = '';
        $attrs = app(App\Support\Media\ImageVariants::class)->attributes($src, $sizes);
        foreach ($dims ? $attrs : array_diff_key($attrs, ['width' => 1, 'height' => 1]) as $k => $v) {
            $out .= ' '.$k.'="'.e((string) $v).'"';
        }

        return new Illuminate\Support\HtmlString(ltrim($out));
    }
}

if (! function_exists('brand_icon')) {
    /** A602 · Адрес значка приложения с версией файла: сменилась картинка — сменился адрес. */
    function brand_icon(string $file): string
    {
        return asset('images/brand/'.$file).'?v='.(int) @filemtime(public_path('images/brand/'.$file));
    }
}

if (! function_exists('day_format')) {
    /** A607 · «5 августа», а в другом году — «5 августа 2025»: старая публикация не должна выглядеть свежей. $month: F — полностью, M — коротко. */
    function day_format(?Carbon\CarbonInterface $date, string $month = 'F'): string
    {
        return $date ? $date->translatedFormat('j '.$month.($date->isCurrentYear() ? '' : ' Y')) : '';
    }
}
