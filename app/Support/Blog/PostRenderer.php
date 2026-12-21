<?php

namespace App\Support\Blog;

use App\Models\Post;
use App\Support\Media\ImageVariants;
use Illuminate\Support\Str;

/**
 * A37 · Отрисовка тела публикации для витрины:
 *  — якоря у заголовков H2/H3 и оглавление;
 *  — живые вставки продуктов <div data-embed="…" data-slug="…"> → карточки с текущими ставками/условиями
 *    (данные берутся в момент показа, поэтому статья не устаревает при смене ставок);
 *  — таблицы в обёртке с горизонтальной прокруткой;
 *  — галереи в едином формате (A52, Gallery); лайтбокс по клику на картинку — resources/js/lightbox.js.
 */
class PostRenderer
{
    /** A568 · ширина колонки текста статьи: на телефоне — экран, на компьютере — до 720 px. */
    public const BODY_SIZES = '(min-width: 768px) 720px, 100vw';

    /** @return array{html: string, toc: list<array{id: string, text: string, level: int}>} */
    public function render(Post $post): array
    {
        $html = Gallery::normalizeHtml((string) $post->body); // A52 · старые галереи WordPress → сетка, data-count для CSS
        $toc = [];
        $used = [];

        $html = preg_replace_callback('#<h([234])(?:\s+id="([^"]*)")?>(.*?)</h\1>#su', function ($m) use (&$toc, &$used) {
            $text = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5));
            $base = $m[2] ?: (Str::slug(Str::limit($text, 60, ''), '-', 'ru') ?: 'razdel');
            $id = $base;
            for ($i = 2; isset($used[$id]); $i++) {
                $id = $base.'-'.$i;
            }
            $used[$id] = true;
            if ($m[1] !== '4' && $text !== '') {
                $toc[] = ['id' => $id, 'text' => $text, 'level' => (int) $m[1]];
            }

            return '<h'.$m[1].' id="'.$id.'">'.$m[3].'<a href="#'.$id.'" class="h-anchor" aria-label="Ссылка на раздел">#</a></h'.$m[1].'>';
        }, $html);


        // A43 · ссылка на свой аудиофайл отдельным абзацем — плеер
        $html = preg_replace_callback('~<p>\s*<a href="(/uploads/[^"?#]+\.(?:mp3|m4a|ogg|wav))"[^>]*>(.*?)</a>\s*</p>~iu',
            fn ($m) => '<figure class="post-audio"><audio controls preload="none" src="'.$m[1].'"></audio><figcaption>'.$m[2].'</figcaption></figure>', $html);

        // A575 · у таблицы могут быть атрибуты — раньше обёртка с прокруткой ставилась только голому <table>
        $html = preg_replace(['#<table(\s[^>]*)?>#', '#</table>#'], ['<div class="prose-table"><table$1>', '</table></div>'], $html);
        // числовые ячейки («1 000 000 ₸», «16,5%») — без переноса и по правому краю
        $html = preg_replace_callback('#<(td|th)((?:\s[^>]*)?)>((?:<p>)?)([^<]{1,40})((?:</p>)?)</\1>#u', fn ($m) => preg_match('/^[\s\x{00A0}\d.,%₸$€₽¥+−–-]+$/u', html_entity_decode($m[4])) && preg_match('/\d/', $m[4])
            ? '<'.$m[1].$m[2].' class="num">'.$m[3].$m[4].$m[5].'</'.$m[1].'>' : $m[0], $html);

        // A578 · живые вставки — после обёртки таблиц: у сравнения своя таблица с прокруткой
        $html = preg_replace_callback('#<div\s+([^>]*data-embed[^>]*)>\s*</div>#u', function ($m) {
            $attr = fn (string $n) => preg_match('/'.$n.'="([^"]*)"/', $m[1], $x) ? html_entity_decode($x[1]) : '';

            return $attr('data-embed') === 'compare'
                ? $this->compare(array_filter(explode(',', $attr('data-items'))))
                : $this->embed($attr('data-embed'), $attr('data-slug'), $attr('data-view') ?: 'row');
        }, $html);

        // A283: фото раскодируются вне основного потока — на телефоне прокрутка не замирает на больших снимках
        $html = preg_replace('#<img(?![^>]*\sdecoding=)#', '<img decoding="async"', $html);
        // A568 · свои фото в тексте — srcset из WebP-копий под ширину колонки статьи; width/height — если их не было,
        // чтобы текст не прыгал при загрузке. Чужие картинки и уже размеченные srcset не трогаем.
        $images = app(ImageVariants::class);
        $html = preg_replace_callback('#<img\b([^>]*)>#i', function ($m) use ($images) {
            if (stripos($m[1], 'srcset=') !== false || ! preg_match('/\ssrc="([^"]+)"/i', $m[1], $src)) {
                return $m[0];
            }
            $add = '';
            foreach ($images->attributes(html_entity_decode($src[1]), self::BODY_SIZES) as $k => $v) {
                if (! preg_match('/\s'.$k.'=/i', $m[1])) {
                    $add .= ' '.$k.'="'.e((string) $v).'"';
                }
            }

            return $add === '' ? $m[0] : '<img'.$add.$m[1].'>';
        }, $html);

        return ['html' => $html, 'toc' => $toc];
    }

    /** Карточка вставки или пусто, если продукт скрыт/удалён. */
    public function embed(string $type, string $slug, string $view = 'row'): string
    {
        if ($type === 'youtube') { // A43 · видео; A217 · заглушка: YouTube грузится только по нажатию (без VPN в РФ/КЗ iframe вешал загрузку страницы)
            return preg_match('/^[A-Za-z0-9_-]{6,20}$/', $slug)
                ? '<figure class="embed-video"><button type="button" class="yt-facade'.(($thumb = YoutubeThumbs::url($slug)) ? ' has-thumb' : '').'" data-yt="'.$slug.'" aria-label="Смотреть видео YouTube">'
                    .($thumb ? '<img class="yt-thumb" src="'.$thumb.'" alt="" loading="lazy" decoding="async">' : '') // A285: превью со своего сервера
                    .'<span class="yt-play" aria-hidden="true"><svg viewBox="0 0 24 24" width="28" height="28"><path fill="currentColor" d="M8 5.5v13l11-6.5z"/></svg></span>'
                    .'<span class="yt-label">Видео YouTube</span></button>'
                    .'<a class="yt-link" href="https://www.youtube.com/watch?v='.$slug.'" target="_blank" rel="noopener">Открыть на YouTube ↗</a></figure>'
                : '';
        }
        // A578 · данные карточки — EmbedCard (все виды продуктов), вид — строка или большая карточка
        $c = EmbedCard::for($type, $slug);

        return $c ? view('blog.embeds.'.(in_array($view, EmbedCard::VIEWS, true) ? $view : 'row'), ['c' => $c])->render() : '';
    }

    /** A578 · Живое сравнение: ключи «тип:адрес», 2–4 видимых продукта; меньше двух — одной строкой или ничего. */
    public function compare(array $keys): string
    {
        $cards = collect(array_slice($keys, 0, 4))->map(fn ($k) => EmbedCard::for(...array_pad(explode(':', trim($k), 2), 2, '')))->filter()->values()->all();

        return match (true) {
            count($cards) >= 2 => view('blog.embeds.compare', ['cards' => $cards])->render(),
            count($cards) === 1 => view('blog.embeds.row', ['c' => $cards[0]])->render(),
            default => '',
        };
    }
}
