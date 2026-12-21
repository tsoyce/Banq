<?php

namespace App\Support\Blog;

/**
 * A37 · Очистка HTML публикации по белому списку (редактор, импорт, API).
 * Остаётся только разметка, которую умеет редактор: абзацы, заголовки H2–H4, списки, цитаты, код,
 * ссылки (http/https/mailto/относительные), картинки с подписями, галереи <figure data-gallery> (A52), таблицы, врезки <aside data-tone>,
 * вставки продуктов <div data-embed="bank|deposit|card|package|payment_system|loan" data-slug>, видео <div data-embed="youtube" data-slug="ID"> (A43).
 * Всё прочее (script, style, on*-атрибуты, javascript:-ссылки, iframe) выбрасывается, текст сохраняется.
 */
class HtmlSanitizer
{
    /** Тег → разрешённые атрибуты. */
    private const ALLOWED = [
        'p' => ['style'], 'br' => [], 'hr' => [], 'h2' => ['id', 'style'], 'h3' => ['id', 'style'], 'h4' => ['id', 'style'], // A576 · style — только выравнивание
        'details' => [], 'summary' => [], // A576 · спойлер «вопрос — ответ»
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'del' => [], 'mark' => ['data-color'], 'sup' => [], 'sub' => [], 'code' => ['class'],
        'a' => ['href', 'title', 'target', 'rel', 'data-button'], 'ul' => [], 'ol' => ['start'], 'li' => [], 'blockquote' => [], 'pre' => [],
        'figure' => ['data-gallery', 'data-size', 'data-align'], 'figcaption' => [], 'img' => ['src', 'alt', 'width', 'height', 'title', 'data-size', 'data-align'], // A577 · размер и обтекание картинки
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => ['colspan', 'rowspan', 'colwidth', 'style'], 'td' => ['colspan', 'rowspan', 'colwidth', 'style'], 'colgroup' => [], 'col' => ['style'], // A575 · ширина колонок и выравнивание из редактора
        'aside' => ['data-tone'], 'div' => ['data-embed', 'data-slug', 'data-view', 'data-items', 'data-columns', 'data-column'], 'span' => ['data-color'], // A577 · колонки, цвет текста
    ];

    /** A577 · Палитра цвета текста и маркера (те же имена — в editor.js COLORS и в blog.css). */
    private const COLORS = ['brand', 'green', 'orange', 'red', 'gray'];

    /** Теги, которые удаляются вместе с содержимым. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'noscript', 'template', 'svg', 'math', 'head', 'title', 'meta', 'link'];

    public const TONES = ['info', 'tip', 'warn', 'money'];

    public const EMBEDS = ['bank', 'deposit', 'card', 'package', 'payment_system', 'loan', 'youtube', 'card_tier', 'perk', 'author_rating', 'compare']; // A43 · youtube: data-slug = id видео; A87: loan

    public function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><body><div id="__root">'.$html.'</div></body>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__root');
        if (! $root) {
            return e(strip_tags($html));
        }
        $this->walk($root);
        Gallery::normalize($root); // A52 · галереи — единый формат <figure data-gallery>

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        // пустые абзацы, которые оставляет редактор в конце
        return trim(preg_replace('#(<p>(\s|&nbsp;|<br>)*</p>\s*)+$#u', '', $out));
    }

    private function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);

                continue;
            }
            if ($tag === 'h1') { // заголовок страницы один — H1 в теле становится H2
                $child = $this->rename($child, 'h2');
                $tag = 'h2';
            }
            if (! array_key_exists($tag, self::ALLOWED)) {
                $this->walk($child);
                $this->unwrap($child);

                continue;
            }

            $this->filterAttributes($child, $tag);

            // A577 · колонки остаются: <div data-columns> только с <div data-column> внутри, колонка — только внутри колонок; число колонок считается заново
            if ($tag === 'div' && $child->hasAttribute('data-columns')) {
                foreach (iterator_to_array($child->childNodes) as $c) {
                    if (! ($c instanceof \DOMElement && strtolower($c->tagName) === 'div' && $c->hasAttribute('data-column'))) {
                        $child->removeChild($c);
                    }
                }
                $n = $child->childNodes->length;
                if ($n >= 2 && $n <= 3) {
                    $child->setAttribute('data-columns', (string) $n);
                    foreach (iterator_to_array($child->childNodes) as $c) {
                        foreach (iterator_to_array($c->attributes) as $at) {
                            if ($at->name !== 'data-column') {
                                $c->removeAttribute($at->name);
                            }
                        }
                        $c->removeAttribute('data-column');
                        $c->setAttribute('data-column', ''); // единый вид: data-column="" 
                        $this->walk($c);
                    }

                    continue;
                }
            }
            if ($tag === 'div' && ! $child->hasAttribute('data-embed')) {
                $this->walk($child);
                $this->unwrap($child);

                continue;
            }
            if ($tag === 'div') { // вставка продукта — пустой узел, содержимое рисует сервер
                while ($child->firstChild) {
                    $child->removeChild($child->firstChild);
                }

                continue;
            }
            if ($tag === 'img' && ! $child->getAttribute('src')) {
                $node->removeChild($child);

                continue;
            }
            $this->walk($child);
        }
    }

    private function filterAttributes(\DOMElement $el, string $tag): void
    {
        $allowed = self::ALLOWED[$tag];
        foreach (iterator_to_array($el->attributes) as $attr) {
            $name = strtolower($attr->name);
            if (! in_array($name, $allowed, true)) {
                $el->removeAttribute($attr->name);
            }
        }

        if ($tag === 'a') {
            $href = $this->safeUrl($el->getAttribute('href'), allowMail: true);
            $href === null ? $el->removeAttribute('href') : $el->setAttribute('href', $href);
            $external = $href && preg_match('#^https?://#i', $href) && ! str_starts_with($href, url('/'));
            $el->removeAttribute('target');
            if ($external) {
                $el->setAttribute('target', '_blank');
                $el->setAttribute('rel', 'noopener nofollow');
            } else {
                $el->removeAttribute('rel');
            }
        }
        if ($tag === 'img') {
            $src = $this->safeUrl($el->getAttribute('src'));
            $src === null ? $el->removeAttribute('src') : $el->setAttribute('src', $src);
            foreach (['width', 'height'] as $d) {
                if ($el->hasAttribute($d) && ! ctype_digit($el->getAttribute($d))) {
                    $el->removeAttribute($d);
                }
            }
            $el->setAttribute('loading', 'lazy');
        }
        if ($tag === 'code' && $el->hasAttribute('class') && ! preg_match('/^language-[a-z0-9+#-]{1,20}$/i', $el->getAttribute('class'))) {
            $el->removeAttribute('class');
        }
        if ($tag === 'aside' && ! in_array($el->getAttribute('data-tone'), self::TONES, true)) {
            $el->setAttribute('data-tone', 'info');
        }
        if ($tag === 'div' && $el->hasAttribute('data-embed')) {
            // A578 · сравнение — список «тип:адрес» на 2–4 продукта вместо одного адреса; вид — строка или карточка
            $type = $el->getAttribute('data-embed');
            $ok = $type === 'compare'
                ? preg_match('/^[a-z_]{2,20}:[a-z0-9_-]{1,191}(,[a-z_]{2,20}:[a-z0-9_-]{1,191}){1,3}$/i', $el->getAttribute('data-items'))
                : in_array($type, self::EMBEDS, true) && preg_match('/^[a-z0-9_-]{1,191}$/i', $el->getAttribute('data-slug'));
            if (! $ok) {
                foreach (['data-embed', 'data-slug', 'data-items', 'data-view'] as $a) {
                    $el->removeAttribute($a);
                }
            }
            if ($el->hasAttribute('data-view') && ! in_array($el->getAttribute('data-view'), ['row', 'card'], true)) {
                $el->removeAttribute('data-view');
            }
            $type === 'compare' ? $el->removeAttribute('data-slug') : $el->removeAttribute('data-items');
        }
        // A577 · значения из редактора — только из своих списков: размер s|m, обтекание left|right, цвет из палитры (число колонок — в walk)
        $only = ['data-size' => ['s', 'm'], 'data-align' => ['left', 'right'], 'data-color' => self::COLORS, 'data-column' => [''], 'data-button' => ['']];
        foreach ($only as $attr => $values) {
            if ($el->hasAttribute($attr) && ! in_array($el->getAttribute($attr), $values, true)) {
                $el->removeAttribute($attr);
            }
        }
        if ($tag === 'figure' && $el->hasAttribute('data-gallery')) { // A52
            $el->setAttribute('data-gallery', Gallery::layout($el->getAttribute('data-gallery')));
        }
        if (in_array($tag, ['th', 'td'], true)) {
            foreach (['colspan', 'rowspan'] as $s) {
                if ($el->hasAttribute($s) && ! (ctype_digit($el->getAttribute($s)) && (int) $el->getAttribute($s) <= 20)) {
                    $el->removeAttribute($s);
                }
            }
            // A575 · ширина, которую автор задал перетаскиванием границы, — только числа в пикселях
            if ($el->hasAttribute('colwidth') && ! preg_match('/^\d{1,4}(,\d{1,4}){0,19}$/', $el->getAttribute('colwidth'))) {
                $el->removeAttribute('colwidth');
            }
            // A575 · из стилей ячейки остаётся одно выравнивание — остальное могло прийти вставкой из Word
            $this->keepStyle($el, '/(?:^|;)\s*text-align\s*:\s*(left|center|right)\s*(?:;|$)/i', 'text-align: %s');
        }
        if (in_array($tag, ['p', 'h2', 'h3', 'h4'], true)) { // A576 · выравнивание абзаца и заголовка; left — по умолчанию, его не храним
            $this->keepStyle($el, '/(?:^|;)\s*text-align\s*:\s*(center|right)\s*(?:;|$)/i', 'text-align: %s');
        }
        if ($tag === 'col') { // A575 · <col style="width: 120px"> из перетаскивания границы колонки
            $this->keepStyle($el, '/(?:^|;)\s*width\s*:\s*(\d{1,4})px\s*(?:;|$)/i', 'width: %spx');
        }
        if ($tag === 'ol' && $el->hasAttribute('start') && ! ctype_digit($el->getAttribute('start'))) {
            $el->removeAttribute('start');
        }
        if (in_array($tag, ['h2', 'h3', 'h4'], true) && $el->hasAttribute('id') && ! preg_match('/^[a-z0-9-]{1,80}$/', $el->getAttribute('id'))) {
            $el->removeAttribute('id');
        }
    }

    /** http(s), относительный путь, якорь; mailto — только для ссылок. Иначе null. */
    private function safeUrl(string $url, bool $allowMail = false): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES | ENT_HTML5));
        // браузер выкидывает пробелы и управляющие символы из схемы («java\tscript:») — убираем их до проверки
        $url = preg_replace('/[\x00-\x20\x7F]+/', '', $url);
        if ($url === '') {
            return null;
        }
        if (preg_match('#^(https?://|/(?!/)|\#)#i', $url) || ($allowMail && preg_match('#^mailto:[^\s<>"]+$#i', $url))) {
            return $url;
        }
        // «example.com/path» без схемы — считаем внешней ссылкой
        if (! preg_match('#^[a-z][a-z0-9+.-]*:#i', $url) && ! str_starts_with($url, '//') && preg_match('#^[\w-]+(\.[\w-]+)+(/|$)#u', $url)) {
            return 'https://'.$url;
        }

        return null;
    }

    /** A575 · Оставить из style одно свойство по шаблону (значение — первая группа), иначе снять style. */
    private function keepStyle(\DOMElement $el, string $pattern, string $format): void
    {
        if (! $el->hasAttribute('style')) {
            return;
        }
        preg_match($pattern, $el->getAttribute('style'), $m)
            ? $el->setAttribute('style', sprintf($format, strtolower($m[1])))
            : $el->removeAttribute('style');
    }

    private function unwrap(\DOMElement $el): void
    {
        $parent = $el->parentNode;
        while ($el->firstChild) {
            $parent->insertBefore($el->firstChild, $el);
        }
        $parent->removeChild($el);
    }

    private function rename(\DOMElement $el, string $tag): \DOMElement
    {
        $new = $el->ownerDocument->createElement($tag);
        while ($el->firstChild) {
            $new->appendChild($el->firstChild);
        }
        $el->parentNode->replaceChild($new, $el);

        return $new;
    }
}
