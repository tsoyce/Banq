<?php

namespace App\Support;

use DOMDocument;
use DOMElement;

/**
 * A591 · Можно ли показать чужой SVG с нашего домена. Разбираем файл как XML и пускаем только известные теги рисунка:
 * поиск запрещённых слов обходился записью с префиксом пространства имён. Не разобрался — не принимаем.
 */
final class SafeSvg
{
    private const SVG = 'http://www.w3.org/2000/svg';

    /** Пространства имён, в которых браузер исполняет или встраивает содержимое. */
    private const FORBIDDEN_NS = ['http://www.w3.org/1999/xhtml', 'http://www.w3.org/1998/Math/MathML', 'http://www.w3.org/2001/xml-events'];

    private const TAGS = [
        'svg', 'g', 'defs', 'symbol', 'use', 'title', 'desc', 'metadata', 'switch', 'view', 'style',
        'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'text', 'tspan', 'textPath', 'image', 'marker',
        'linearGradient', 'radialGradient', 'stop', 'pattern', 'clipPath', 'mask', 'filter',
        'feBlend', 'feColorMatrix', 'feComponentTransfer', 'feComposite', 'feConvolveMatrix', 'feDiffuseLighting', 'feDisplacementMap',
        'feDistantLight', 'feDropShadow', 'feFlood', 'feFuncA', 'feFuncB', 'feFuncG', 'feFuncR', 'feGaussianBlur', 'feImage', 'feMerge',
        'feMergeNode', 'feMorphology', 'feOffset', 'fePointLight', 'feSpecularLighting', 'feSpotLight', 'feTile', 'feTurbulence',
    ];

    public static function check(string $svg): bool
    {
        if (trim($svg) === '' || preg_match('/<!ENTITY|<\?xml-stylesheet/i', $svg)) {
            return false;
        }
        $doc = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $ok = $doc->loadXML($svg, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if (! $ok || $doc->documentElement?->localName !== 'svg') {
            return false;
        }
        foreach ($doc->getElementsByTagName('*') as $el) {
            if (! self::element($el)) {
                return false;
            }
        }

        return true;
    }

    private static function element(DOMElement $el): bool
    {
        $ns = $el->namespaceURI;
        if (in_array($ns, self::FORBIDDEN_NS, true)) {
            return false;
        }
        // служебные теги редакторов (Inkscape, Illustrator, RDF) в своём пространстве имён браузер не рисует
        if (($ns === null || $ns === self::SVG) && ! in_array($el->localName, self::TAGS, true)) {
            return false;
        }
        if ($el->localName === 'style' && ! self::css($el->textContent)) {
            return false;
        }
        foreach ($el->attributes as $a) {
            $name = strtolower($a->localName);
            $value = preg_replace('/[\x00-\x20]+/', '', $a->value); // браузер пропускает пробелы внутри «java script:»
            if (str_starts_with($name, 'on') || stripos($value, 'javascript:') !== false
                || (in_array($name, ['href', 'src'], true) && ! preg_match('~^(#|data:image/(png|jpe?g|gif|webp);)~i', $value))
                || ! self::css($a->value)) {
                return false;
            }
        }

        return true;
    }

    /** Стили без загрузки чужих файлов: url() — только на свой элемент (#id) или картинку внутри файла. */
    private static function css(string $css): bool
    {
        return ! preg_match('~@import|expression\s*\(|-moz-binding|url\(\s*["\']?\s*(?!#|data:image/(?:png|jpe?g|gif|webp);|["\'\s])~i', $css);
    }
}
