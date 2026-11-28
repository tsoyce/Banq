<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/**
 * A10/A13 · Главная. A61: блоки главной — виджеты (App\Widgets\WidgetRegistry), данные каждого блока
 * собирает App\Widgets\WidgetData при выводе — контроллеру считать нечего.
 */
class HomeController extends Controller
{
    public function __invoke(): View|\Symfony\Component\HttpFoundation\Response
    {
        // A42 · короткие ссылки WordPress (/?p=123, /?page_id=45) — на новые адреса
        if (request()->hasAny(\App\Models\Redirect::QUERY_KEYS) && ($r = PageController::redirectFor(request()))) {
            return $r;
        }

        return view('home');
    }
}
