<?php

namespace Tests\Feature;

use App\Support\SafeSvg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A591 · Защитные заголовки и проверка чужого SVG. */
class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_send_protective_headers(): void
    {
        $this->markInstalled();
        foreach (['/', '/login', '/robots.txt', '/no-such-page'] as $url) {
            $this->get($url)->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
    }

    public static function unsafe(): array
    {
        $s = fn (string $in, string $attr = '') => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" '.$attr.'>'.$in.'</svg>';

        return [
            'скрипт' => [$s('<script>1</script>')],
            'скрипт с префиксом' => [$s('<s:script xmlns:s="http://www.w3.org/2000/svg">1</s:script>')],
            'обработчик' => [$s('<path d="M0 0"/>', 'onload="x()"')],
            'обработчик с переводом строки' => [$s("<path d='M0 0'\nonclick='x()'/>")],
            'html внутри' => [$s('<foreignObject><b xmlns="http://www.w3.org/1999/xhtml"/></foreignObject>')],
            'html с префиксом' => [$s('<h:iframe xmlns:h="http://www.w3.org/1999/xhtml" src="#"/>')],
            'ссылка' => [$s('<a xlink:href="javascript:x()"><path/></a>')],
            'кодированная ссылка' => [$s('<use href="java&#10;script:x()"/>')],
            'подмена ссылки анимацией' => [$s('<animate attributeName="href" to="javascript:x()"/>')],
            'чужая картинка' => [$s('<image href="https://example.com/a.png"/>')],
            'svg внутри data' => [$s('<image href="data:image/svg+xml;base64,AAAA"/>')],
            'чужой стиль' => [$s('<style>@import "https://example.com/a.css";</style>')],
            'чужой url в стиле' => [$s('<path style="fill:url(https://example.com/a)"/>')],
            'сущность' => ['<!DOCTYPE svg [<!ENTITY x "y">]>'.$s('&x;')],
            'стиль инструкцией' => ['<?xml-stylesheet href="https://example.com/a.xsl"?>'.$s('')],
            'не svg' => ['<html><body/></html>'],
            'битый' => ['<svg><path></svg>'],
        ];
    }

    #[DataProvider('unsafe')]
    public function test_unsafe_svg_is_rejected(string $svg): void
    {
        $this->assertFalse(SafeSvg::check($svg));
    }

    public function test_ordinary_drawings_are_accepted(): void
    {
        $this->assertTrue(SafeSvg::check('<?xml version="1.0" encoding="UTF-8"?><!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd"><!-- logo -->
            <svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" xmlns:sodipodi="http://sodipodi.sourceforge.net/DTD/sodipodi-0.dtd" viewBox="0 0 9 9">
            <sodipodi:namedview id="v"/><defs><linearGradient id="g"><stop offset="0"/></linearGradient><path id="p" d="M0 0h9"/></defs>
            <style>.a{fill:url(#g)}</style><use xlink:href="#p" class="a"/><path fill="url(\'#g\')" d="M1 1z"/><image href="data:image/png;base64,iVBORw0="/></svg>'));
        $this->assertTrue(SafeSvg::check('<svg><path d="M0 0"/></svg>'));
        $files = [...glob(public_path('flags/*/*.svg')), ...glob(public_path('images/*.svg')), ...glob(public_path('images/*/*.svg'))];
        $this->assertGreaterThan(100, count($files));
        $this->assertSame([], array_values(array_filter($files, fn ($f) => ! SafeSvg::check((string) file_get_contents($f)))));
    }
}
