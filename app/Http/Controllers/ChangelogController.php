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
        // техническое по умолчанию свёрнуто у посетителя: ?all=1 — показать всё
        return view('changelog.index', [
            'releases' => $releases,
            'current' => $releases[0] ?? null,
            'counts' => collect($releases)->flatMap(fn ($r) => $r['kinds'])->all(),
        ]);
    }
}
