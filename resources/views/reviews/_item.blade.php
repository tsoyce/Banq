{{--
    A18 · Отзыв в ленте. $r — App\Models\Review (approved), $showTarget — показать предмет (лента, рейтинги, профиль; старое имя — $showBank).
    A90 · Предмет любого вида, оценки по критериям, плюсы и минусы, «рекомендую», стаж клиента, жалоба читателя.
    На странице банка ($onBank) у отзыва о продукте банка видна подпись продукта.
--}}
@php
    $showTarget = ($showTarget ?? false) || ($showBank ?? false);
    $profile = $r->user->profileUrl();
    $aboutProduct = ! $showTarget && ($onBank ?? false) && $r->reviewable_type !== 'bank';
@endphp
<article id="review-{{ $r->id }}" class="rv-item py-5 border-t border-[var(--line)] first:border-t-0 scroll-mt-32">
    <header class="flex items-start gap-3">
        {{-- A28 · аватар и имя ведут на публичный профиль автора (если он открыт) --}}
        @if ($profile)<a href="{{ $profile }}" class="shrink-0">@include('partials.avatar', ['u' => $r->user])</a>@else @include('partials.avatar', ['u' => $r->user]) @endif
        <div class="min-w-0 flex-1">
            <p class="font-semibold leading-tight">@if ($profile && ! request()->routeIs('profile.show'))<a href="{{ $profile }}" class="hover:underline">{{ $r->user->name }}</a>@else{{ $r->user->name }}@endif
                @if ($showTarget && $r->reviewable)<span class="muted font-normal">{{ \App\Services\Reviews\ReviewTargets::TYPES[$r->reviewable_type]['about'] ?? 'о' }}</span> <a href="{{ $r->targetUrl() }}#review-{{ $r->id }}" class="hover:underline">{{ $r->targetTitle() }}</a>@endif
            </p>
            <p class="text-xs muted mt-0.5">{{ $r->published_at?->translatedFormat('j F Y') }}@if ($r->usageLabel()) · клиент {{ $r->usageLabel() }}@endif</p>
        </div>
        @include('partials.stars', ['score' => $r->score])
    </header>
    @if ($aboutProduct && $r->reviewable)
        <a href="{{ $r->targetUrl() }}" class="chip mt-3 w-fit hover:underline">@include('partials.icon', ['i' => \App\Services\Reviews\ReviewTargets::TYPES[$r->reviewable_type]['icon'] ?? 'tag', 'c' => 'w-3.5 h-3.5']) {{ $r->typeLabel() }} · {{ $r->targetName() }}</a>
    @endif
    <h3 class="text-[17px] font-semibold mt-3 flex items-center gap-2 flex-wrap">{{ $r->title }}
        @if ($r->recommend !== null)<span class="rv-badge {{ $r->recommend ? 'is-yes' : 'is-no' }}">@include('partials.icon', ['i' => $r->recommend ? 'thumb' : 'x', 'c' => 'w-3.5 h-3.5']) {{ $r->recommend ? 'рекомендую' : 'не рекомендую' }}</span>@endif
    </h3>
    <div class="text-[15px] leading-[1.55] mt-1.5 whitespace-pre-line {{ ($clamp ?? false) ? 'line-clamp-4' : '' }}">{{ $r->body }}</div>
    @if (! ($clamp ?? false) && ($r->pros || $r->cons))
        <div class="rv-pc mt-3">
            @if ($r->pros)<div><p class="rv-pc-h is-pro">@include('partials.icon', ['i' => 'plus', 'c' => 'w-3.5 h-3.5']) Плюсы</p><p class="whitespace-pre-line">{{ $r->pros }}</p></div>@endif
            @if ($r->cons)<div><p class="rv-pc-h is-con">@include('partials.icon', ['i' => 'minus', 'c' => 'w-3.5 h-3.5']) Минусы</p><p class="whitespace-pre-line">{{ $r->cons }}</p></div>@endif
        </div>
    @endif
    @if ($crit = $r->criteriaScores())
        <ul class="rv-crit mt-3">@foreach ($crit as $label => $v)<li><span class="muted">{{ $label }}</span> <b class="tabular">{{ $v }}</b><span class="faint">/5</span></li>@endforeach</ul>
    @endif
    @if ($r->reply)
        <div class="plate p-4 mt-3 text-sm">
            <p class="font-semibold flex items-center gap-2">@include('partials.icon', ['i' => 'quote', 'c' => 'w-4 h-4 muted']) {{ $r->reply_author ?: 'Ответ банка' }}</p>
            <p class="mt-1 whitespace-pre-line">{{ $r->reply }}</p>
        </div>
    @endif
    @unless ($compact ?? $showTarget)
        <footer class="mt-3 flex items-center gap-2 text-sm flex-wrap" x-data="{ report: false }">
            @auth
                @if (auth()->id() !== $r->user_id)
                    <form method="POST" action="{{ route('reviews.vote', $r) }}">@csrf
                        <button class="btn !py-1.5 !px-3 text-[13px] {{ $r->voted ? 'btn-primary' : 'btn-ghost' }}" aria-pressed="{{ $r->voted ? 'true' : 'false' }}">@include('partials.icon', ['i' => 'thumb', 'c' => 'w-4 h-4']) Полезно <span class="tabular opacity-70">{{ $r->helpful }}</span></button>
                    </form>
                    @if ($r->reported)
                        <span class="text-[13px] faint">жалоба отправлена</span>
                    @else
                        <button type="button" class="btn btn-ghost !py-1.5 !px-3 text-[13px] muted" @click="report = ! report" :aria-expanded="report">Пожаловаться</button>
                    @endif
                @else
                    <span class="chip">ваш отзыв · {{ $r->helpful }} «полезно»</span>
                @endif
            @else
                <a href="{{ route('login', ['to' => request()->getRequestUri()]) }}" class="btn btn-ghost !py-1.5 !px-3 text-[13px]">@include('partials.icon', ['i' => 'thumb', 'c' => 'w-4 h-4']) Полезно <span class="tabular opacity-70">{{ $r->helpful }}</span></a>
            @endauth
            @if ($r->edited_by_moderator)<span class="text-xs faint ml-auto">поправлен модератором</span>@endif
            @auth
                @if (auth()->id() !== $r->user_id && ! $r->reported)
                    <form method="POST" action="{{ route('reviews.report', $r) }}" x-show="report" x-cloak x-transition class="plate p-3 w-full flex flex-col sm:flex-row gap-2">
                        @csrf
                        <select name="reason" class="input !bg-[var(--card)] !py-2 sm:w-56" required aria-label="Причина жалобы">
                            @foreach (\App\Models\Review::REPORT_REASONS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                        </select>
                        <input name="note" class="input !bg-[var(--card)] !py-2 flex-1" maxlength="255" placeholder="Комментарий (необязательно)">
                        <button class="btn btn-primary !py-2">Отправить</button>
                    </form>
                @endif
            @endauth
        </footer>
    @endunless
</article>
