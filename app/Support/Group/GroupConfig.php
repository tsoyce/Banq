<?php

namespace App\Support\Group;

use App\Support\Settings;

/**
 * A503 · Общая настройка облака группы TSOY. Живёт здесь, на tsoy.in (ядро группы), отдаётся всем сайтам
 * по /group/config.json — виджет tsoy-group.js 1.3.0 подтягивает правки без перевыкладки сайтов.
 * Знаки и цвета сервисов остаются в самом виджете: здесь выбирается только какой знак у проекта.
 */
class GroupConfig
{
    /** Знаки, которые умеет рисовать виджет (SERVICES в tsoy-group.js). */
    public const MARKS = ['tsoy' => 'TSOY', 'tsoy-in' => 'TSOY.IN', 'tsoy-id' => 'TSOY ID', 'tsoy-cloud' => 'TSOY.CLOUD', 'xsatsu' => 'XSatsu', 'cv' => 'CV'];

    public const MAX = 12;

    public static function defaults(): array
    {
        return [
            'projects' => [
                ['id' => 'tsoy-in', 'mark' => 'tsoy-in', 'name' => 'TSOY.IN', 'url' => 'https://tsoy.in', 'ru' => 'Банки, карты, вклады', 'en' => 'Banks, cards, deposits'],
                ['id' => 'tsoy-id', 'mark' => 'tsoy-id', 'name' => 'TSOY ID', 'url' => 'https://id.tsoy.my', 'ru' => 'Один вход везде', 'en' => 'One sign-in everywhere'],
                ['id' => 'tsoy-cloud', 'mark' => 'tsoy-cloud', 'name' => 'TSOY.CLOUD', 'url' => 'https://tajelo.ru', 'ru' => 'Файлы, чаты, звонки', 'en' => 'Files, chats, calls'],
                ['id' => 'xsatsu', 'mark' => 'xsatsu', 'name' => 'XSatsu', 'url' => 'https://o.utmns.ru', 'ru' => 'Пригласительные и дипломы', 'en' => 'Invitations and diplomas'],
                ['id' => 'cv', 'mark' => 'cv', 'name' => 'CV', 'url' => 'https://cv.tsoy.in', 'ru' => 'Опыт и проекты', 'en' => 'Experience and work'],
            ],
            'author_url' => 'https://tsoy.in/author',
            'id_url' => 'https://id.tsoy.my',
            'texts' => [
                'ru' => ['group' => 'Проекты TSOY', 'id' => 'Вход во все проекты через TSOY ID', 'author' => 'Об авторе'],
                'en' => ['group' => 'TSOY projects', 'id' => 'One TSOY ID for every project', 'author' => 'Author'],
            ],
        ];
    }

    /** Текущая настройка: сохранённое поверх умолчаний. */
    public static function get(): array
    {
        $saved = app(Settings::class)->get('group.config');

        $base = self::defaults();
        if (! is_array($saved) || empty($saved['projects'])) {
            return $base;
        }
        $merged = array_replace_recursive($base, array_diff_key($saved, ['projects' => 1]));
        $merged['projects'] = array_values($saved['projects']);

        return $merged;
    }

    /** То, что уходит виджетам: с версией, чтобы видеть, что правка дошла. */
    public static function public(): array
    {
        $saved = app(Settings::class)->get('group.updated_at');

        return ['v' => 1, 'updated_at' => $saved] + self::get();
    }
}
