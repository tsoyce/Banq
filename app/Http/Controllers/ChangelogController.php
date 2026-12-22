<?php

namespace App\Http\Controllers;

use App\Support\Changelog;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A110 · /changelog — что нового на сайте: версии и изменения простыми словами. */
class ChangelogController extends Controller
{
    /** A596 · Сначала последние выпуски, остальные — по кнопке (?all=1): страница росла с каждым выпуском. */
    private const RECENT = 12;

    public function __invoke(Request $request): View
    {
        $releases = Changelog::releases();
        $all = $request->boolean('all') || count($releases) <= self::RECENT;

        return view('changelog.index', [
            'releases' => $releases,
            'shown' => $all ? $releases : array_slice($releases, 0, self::RECENT),
            'current' => $releases[0] ?? null,
            'counts' => self::counts($releases),
        ]);
    }

    /** Сумма пунктов по видам изменений во всех выпусках. */
    public static function counts(array $releases): array
    {
        $sum = [];
        foreach ($releases as $r) {
            foreach ($r['kinds'] as $k => $n) {
                $sum[$k] = ($sum[$k] ?? 0) + $n;
            }
        }

        return $sum;
    }
}
