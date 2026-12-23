<?php

namespace App\Http\Controllers;

use App\Support\Chat\SupportChat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** A603 · Кто пишет в чат поддержки: подписанный билет вошедшего, 204 — гость. Спрашивается, когда чат открывают. */
class ChatTicketController extends Controller
{
    public function __invoke(Request $request): JsonResponse|Response
    {
        $user = $request->user();
        $ticket = $user && SupportChat::shown() ? SupportChat::ticket($user) : null;

        return ($ticket === null ? response()->noContent() : response()->json(['ticket' => $ticket]))
            ->header('Cache-Control', 'no-store, private');
    }
}
