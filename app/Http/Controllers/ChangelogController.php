<?php

namespace App\Http\Controllers;

use App\Support\Changelog;
use Illuminate\View\View;

/** A110 · /changelog — что нового на сайте: версии и изменения простыми словами. */
class ChangelogController extends Controller
{
    public function __invoke(): View
    {
        $releases = Changelog::releases();
        return view('changelog.index', [
            'releases' => $releases,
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
