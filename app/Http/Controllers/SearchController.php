<?php

namespace App\Http\Controllers;

use App\Services\Search\SiteSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A271 · Поиск по сайту. /search — страница результатов с вкладками по разделам (работает и без JS),
 * /search/suggest — JSON для окна поиска в шапке (по 4 записи на группу).
 */
class SearchController extends Controller
{
    public function index(Request $request, SiteSearch $search): View
    {
        $q = trim((string) $request->query('q'));
        $type = (string) $request->query('type');
        $type = isset(SiteSearch::TYPES[$type]) ? $type : null;
        $res = $q !== '' ? $search->search($q, $type, $type ? 60 : 6) : null;

        return view('search.index', ['q' => $q, 'type' => $type, 'res' => $res]);
    }

    public function suggest(Request $request, SiteSearch $search): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        if (mb_strlen($q) < 2) {
            return response()->json(['q' => $q, 'total' => 0, 'groups' => [], 'swapped' => null]);
        }
        $res = $search->search($q, null, 4);
        $groups = array_values(array_map(fn ($g) => [
            'key' => $g['key'], 'label' => $g['label'], 'count' => $g['count'],
            'more' => $g['count'] > count($g['items']) ? route('search', ['q' => $res['q'], 'type' => $g['key']]) : null,
            'items' => array_map(fn ($it) => array_intersect_key($it, array_flip(['title_html', 'sub', 'url', 'mark', 'external', 'type'])) + ['icon' => $g['icon']], $g['items']),
        ], $res['groups']));

        return response()->json(['q' => $res['q'], 'total' => $res['total'], 'swapped' => $res['swapped'], 'groups' => $groups,
            'all' => route('search', ['q' => $res['q']])]);
    }
}
