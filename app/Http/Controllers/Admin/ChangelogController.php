<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Changelog;
use Illuminate\View\View;

/** A110 · Админка → Сайт → Версии: что стоит на сервере (версия, коммит, время выкладки) и все выпуски с файлами. */
class ChangelogController extends Controller
{
    public function __invoke(): View
    {
        $releases = Changelog::releases();

        return view('admin.changelog.index', [
            'releases' => $releases,
            'current' => $releases[0] ?? null,
            'deployed' => Changelog::deployed(),
            'repo' => config('banq.changelog.repo'),
            'files' => count(glob(Changelog::dir().'/*.md') ?: []),
        ]);
    }
}
