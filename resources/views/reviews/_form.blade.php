{{--
    A18 · Форма отзыва. A90 · Для любого предмета: $target (модель), $type (bank | deposit | card | package | payment_system),
    $mine (?Review — свой прошлый отзыв об этом предмете), $options — на странице банка: [вид => [slug => название]] продуктов банка
    (выбор меняет адрес формы: отзыв уходит на страницу продукта).
    Оценка, необязательные оценки по критериям вида, заголовок, текст, плюсы/минусы, «рекомендую», стаж клиента.
--}}
@php
    use App\Services\Reviews\ReviewTargets;
    $meta = ReviewTargets::meta($type);
    $criteria = ReviewTargets::criteria($type);
    $options = $options ?? [];
    $action = route('reviews.save', [$type, $target->slug]);
    $min = (int) config('banq.ratings.review_min_length', 80);
    $star = 'M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z';
    $words = [1 => 'ужасно', 2 => 'плохо', 3 => 'нормально', 4 => 'хорошо', 5 => 'отлично'];
@endphp
<section id="review-form" class="card p-6 space-y-4 scroll-mt-32" data-reveal>
    <div>
        <h2 class="font-display font-bold text-xl">{{ $mine ? 'Ваш отзыв' : 'Оцените '.$meta['acc'] }}</h2>
        <p class="text-sm muted mt-1">Отзыв попадёт в народный рейтинг после проверки модератором.</p>
    </div>

    @if (session('review_status'))
        <p class="plate p-3 text-sm flex gap-2" role="status">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4 mt-0.5 text-[var(--ok)] flex-none']) {{ session('review_status') }}</p>
    @endif

    @guest
        <div class="plate p-5 space-y-3 text-center">
            <span class="icon-tile mx-auto !bg-[var(--card)]">@include('partials.icon', ['i' => 'user'])</span>
            <p class="text-sm">Войдите, чтобы оставить отзыв и голосовать «полезно».</p>
            <div class="flex gap-2 justify-center">
                <a href="{{ register_url(parse_url(ReviewTargets::url($target), PHP_URL_PATH).'#review-form') }}" class="btn btn-primary">Регистрация</a>
                <a href="{{ login_url(parse_url(ReviewTargets::url($target), PHP_URL_PATH).'#review-form') }}" class="btn btn-ghost">Войти</a>
            </div>
        </div>
    @else
        @if ($mine)
            <p class="text-sm flex items-center gap-2 flex-wrap">
                <span class="chip {{ $mine->status === 'approved' ? '!text-[var(--ok)]' : ($mine->status === 'rejected' ? '!text-[var(--bad)]' : '') }}">{{ $mine->statusLabel() }}</span>
                @if ($mine->status === 'rejected' && $mine->reject_reason)<span class="muted">Причина: {{ $mine->reject_reason }}</span>@endif
                @if ($mine->status === 'approved')<span class="muted">Правка снова уйдёт на проверку.</span>@endif
            </p>
        @endif
        <form method="POST" action="{{ $action }}" class="space-y-4"
              x-data="{ score: {{ (int) old('score', $mine?->score ?? 0) }}, hover: 0, len: {{ mb_strlen(old('body', $mine?->body ?? '')) }}, more: {{ $mine && ($mine->pros || $mine->cons || $mine->criteria) || old('pros') || old('cons') ? 'true' : 'false' }}, action: @js($action), self: @js($action) }"
              :action="action">
            @csrf
            @if ($options)
                <label class="field"><span>О чём отзыв</span>
                    <select class="input" @change="action = $event.target.value || self" aria-describedby="rv-about-hint">
                        <option value="">{{ ReviewTargets::name($target) }} — в целом</option>
                        @foreach ($options as $kind => $items)
                            <optgroup label="{{ ReviewTargets::TYPES[$kind]['label'] }}">
                                @foreach ($items as $slug => $name)<option value="{{ route('reviews.save', [$kind, $slug]) }}">{{ $name }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <span id="rv-about-hint" class="text-xs faint font-normal">Отзыв о продукте появится на его странице и войдёт в рейтинг банка.</span></label>
            @endif
            <fieldset class="field">
                <legend class="text-[0.85rem] font-semibold mb-1.5">Оценка</legend>
                <div class="star-pick" @mouseleave="hover = 0">
                    @foreach ($words as $n => $word)
                        <label :class="(hover || score) >= {{ $n }} && 'on'" @mouseenter="hover = {{ $n }}" title="{{ $word }}">
                            <input type="radio" name="score" value="{{ $n }}" class="sr-only" x-model.number="score" @checked((int) old('score', $mine?->score) === $n)>
                            <svg class="w-8 h-8" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="{{ $star }}"/></svg>
                            <span class="sr-only">{{ $n }} — {{ $word }}</span>
                        </label>
                    @endforeach
                    <span class="text-sm muted self-center ml-2" x-text="@js($words)[hover || score] || ''"></span>
                </div>
                @error('score')<p class="error">{{ $message }}</p>@enderror
            </fieldset>
            <label class="field"><span>Заголовок</span>
                <input name="title" class="input" maxlength="160" required value="{{ old('title', $mine?->title) }}" placeholder="Коротко: что понравилось или нет">
                @error('title')<p class="error">{{ $message }}</p>@enderror</label>
            <label class="field"><span class="flex justify-between">Отзыв <span class="font-normal tabular" :class="len < {{ $min }} ? 'faint' : 'text-[var(--ok)]'" x-text="len + ' / {{ $min }}+'"></span></span>
                <textarea name="body" class="input !min-h-[140px]" maxlength="5000" required @input="len = $event.target.value.length" placeholder="Как оформляли, как работает приложение и поддержка, что удивило">{{ old('body', $mine?->body) }}</textarea>
                @error('body')<p class="error">{{ $message }}</p>@enderror</label>

            <fieldset class="field">
                <legend class="text-[0.85rem] font-semibold mb-1.5">Рекомендуете?</legend>
                @php $rec = old('recommend', $mine?->recommend === null ? '' : (int) $mine->recommend); @endphp
                <div class="seg">
                    <label><input type="radio" name="recommend" value="1" class="sr-only" @checked((string) $rec === '1')>Да</label>
                    <label><input type="radio" name="recommend" value="0" class="sr-only" @checked((string) $rec === '0')>Нет</label>
                    <label><input type="radio" name="recommend" value="" class="sr-only" @checked((string) $rec === '')>Не скажу</label>
                </div>
            </fieldset>

            <button type="button" class="text-sm font-semibold muted hover:text-[var(--text)] flex items-center gap-1.5" @click="more = ! more" :aria-expanded="more">
                @include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4 transition-transform']) <span x-text="more ? 'Скрыть подробности' : 'Подробнее: критерии, плюсы и минусы'"></span>
            </button>
            <div x-show="more" x-cloak x-transition class="space-y-4">
                @if ($criteria)
                    <div class="space-y-2.5" x-show="action === self">{{-- критерии вида; у продукта из списка банка — без них --}}
                        @foreach ($criteria as $key => $label)
                            @php $cv = (int) old('criteria.'.$key, $mine?->criteria[$key] ?? 0); @endphp
                            <div class="rv-crit-pick" x-data="{ v: {{ $cv }}, h: 0 }">
                                <span class="text-sm">{{ $label }}</span>
                                <div class="star-pick" @mouseleave="h = 0" role="radiogroup" aria-label="{{ $label }}">
                                    @for ($n = 1; $n <= 5; $n++)
                                        <label :class="(h || v) >= {{ $n }} && 'on'" @mouseenter="h = {{ $n }}">
                                            <input type="radio" name="criteria[{{ $key }}]" value="{{ $n }}" class="sr-only" x-model.number="v" @checked($cv === $n)>
                                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="{{ $star }}"/></svg>
                                            <span class="sr-only">{{ $n }}</span>
                                        </label>
                                    @endfor
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
                <label class="field"><span>Плюсы <span class="muted font-normal">(необязательно)</span></span>
                    <textarea name="pros" class="input !min-h-[72px]" maxlength="1000" placeholder="Что понравилось">{{ old('pros', $mine?->pros) }}</textarea></label>
                <label class="field"><span>Минусы <span class="muted font-normal">(необязательно)</span></span>
                    <textarea name="cons" class="input !min-h-[72px]" maxlength="1000" placeholder="Что стоит улучшить">{{ old('cons', $mine?->cons) }}</textarea></label>
                <label class="field"><span>Как давно пользуетесь</span>
                    <select name="usage" class="input">
                        <option value="">Не указывать</option>
                        @foreach (ReviewTargets::USAGE as $k => $label)<option value="{{ $k }}" @selected(old('usage', $mine?->usage) === $k)>{{ $label }}</option>@endforeach
                    </select></label>
            </div>
            <button class="btn btn-primary w-full">{{ $mine ? 'Обновить отзыв' : 'Отправить на проверку' }}</button>
            <p class="text-xs faint">Без мата, рекламы и личных данных. Один отзыв {{ $meta['about'] === 'о банке' ? 'на банк' : 'на продукт' }} — его можно править.</p>
        </form>
    @endguest
</section>
