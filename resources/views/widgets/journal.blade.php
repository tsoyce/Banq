{{-- A62 · Журнал сеткой: карточки публикаций с обложками (blog._card); в узкой колонке — списком с картинками.
     A617 · настройка «Переключатель разделов»: пилюли над сеткой показывают свежее раздела на месте; без JS — ссылки на разделы. --}}
@php($posts = $d['posts'] ?? collect())
@if ($posts->isNotEmpty())
<section class="space-y-4" data-reveal>
    @php($cat = ($s['category'] ?? '') ? \App\Models\PostCategory::find($s['category']) : null)
    @php($sec = $d['section'] ?? null){{-- A135 · раздел журнала --}}
    @include('widgets._head', ['title' => $w['title'] ?: ($sec?->name ?? $cat?->name ?? 'Журнал'), 'icon' => $sec?->icon ?: 'layers', 'href' => $sec ? $sec->url().($cat ? '?c='.$cat->slug : '') : ($cat ? route('blog.category', $cat) : route('blog.index')), 'more' => 'Все'])
    @if ($narrow)
        <div class="card w-card space-y-1">
            @foreach ($posts as $p)
                <a href="{{ $p->url() }}" class="news-row group is-lead !grid-cols-[88px_minmax(0,1fr)]"><span class="news-thumb !aspect-[4/3]">@include('blog._cover', ['post' => $p, 'imgSizes' => '88px'])</span><span class="news-title">{{ $p->title }}</span></a>
            @endforeach
        </div>
    @else
        @php($tabs = $d['tabs'] ?? collect())
        @if ($tabs->isNotEmpty())
            <div x-data="{ tab: '' }" class="space-y-4">
                <x-hscroll label="Разделы журнала">
                    <a href="{{ route('blog.index') }}" class="pill is-active" :class="{ 'is-active': tab === '' }" @click.prevent="tab = ''">Все <span class="count">{{ $tabs->sum('count') }}</span></a>
                    @foreach ($tabs as $t)
                        <a href="{{ $t['section']->url() }}" class="pill" :class="{ 'is-active': tab === '{{ $t['section']->slug }}' }" @click.prevent="tab = '{{ $t['section']->slug }}'">{{ $t['section']->name }} <span class="count">{{ $t['count'] }}</span></a>
                    @endforeach
                </x-hscroll>
                <div class="post-grid is-3" x-show="tab === ''">
                    @foreach ($posts as $i => $p)@include('blog._card', ['post' => $p, 'i' => $i])@endforeach
                </div>
                @foreach ($tabs as $t)
                    <template x-if="tab === '{{ $t['section']->slug }}'">
                        <div class="space-y-4">
                            <div class="post-grid is-3 is-shown">
                                @foreach ($t['posts'] as $i => $p)@include('blog._card', ['post' => $p, 'i' => $i])@endforeach
                            </div>
                            @if ($t['count'] > $t['posts']->count())<a href="{{ $t['section']->url() }}" class="btn btn-ghost !bg-[var(--card)]">Все {{ $t['count'] }}: {{ $t['section']->name }} @include('partials.icon', ['i' => 'arrow', 'c' => 'w-4 h-4'])</a>@endif
                        </div>
                    </template>
                @endforeach
            </div>
        @else
            <div class="post-grid is-3">
                @foreach ($posts as $i => $p)@include('blog._card', ['post' => $p, 'i' => $i])@endforeach
            </div>
        @endif
    @endif
</section>
@endif
