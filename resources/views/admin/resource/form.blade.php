{{-- A24 · Форма ресурса: поля по группам (карточки), подсказки, ошибки; справа — дополнительный блок (ставки вклада и т.п.). --}}
{{-- A70 · «назад к списку» — в хлебных крошках макета (crumbTail) --}}
{{-- A334 · Карточка записи в новой оболочке: полоса разделов со «следящей» подсветкой, справа — сведения и правки,
     внизу — стеклянная полоса «Сохранить» с отметкой несохранённых правок и ⌘S; «Удалить» — в меню «⋯». --}}
@extends('layouts.admin', ['title' => $model ? $resource->title($model) : 'Новая запись', 'crumbTail' => $model ? $resource->title($model) : 'Новая запись'])

@php
    $aside = $model ? $resource->editAside($model) : null;
    $groups = $resource->groups($model);
    $changes = $model ? \App\Support\Tariffs\RecordChanges::for($resource, $model) : [];
    $side = $model !== null;
@endphp

@section('content')
<header class="rec-head">
    <div class="min-w-0">
        <h1 class="font-display font-bold text-3xl">{{ $model ? $resource->title($model) : 'Новая запись' }}</h1>
        @unless ($model)<p class="muted text-sm mt-1">{{ $resource->label() }}</p>@endunless
    </div>
    <div class="flex items-center gap-2">
        @if ($model && ($url = $resource->publicUrl($model)))<a href="{{ $url }}" target="_blank" class="btn btn-ghost !py-2.5 text-sm">@include('partials.icon', ['i' => 'external', 'c' => 'w-4 h-4']) На сайте</a>@endif
        @if ($model && $resource->canDelete())
            <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                <button type="button" class="btn btn-ghost !p-2.5" @click="open = !open" :aria-expanded="open" aria-haspopup="menu" aria-label="Ещё">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="1.8"/><circle cx="12" cy="12" r="1.8"/><circle cx="19" cy="12" r="1.8"/></svg>
                </button>
                <div class="admin-menu" x-show="open" x-cloak x-transition.origin.top.right role="menu">
                    <button form="rec-delete" role="menuitem" class="!text-[var(--bad)]">@include('partials.icon', ['i' => 'trash', 'c' => 'w-4 h-4']) Удалить</button>
                </div>
            </div>
        @endif
    </div>
</header>

<div class="rec {{ $side ? 'has-side' : '' }}">
    <form method="POST" id="rec-form" action="{{ $model ? route('admin.resource.update', [$resource->key(), $model->getKey()]) : route('admin.resource.store', $resource->key()) }}"
          class="rec-main" enctype="multipart/form-data" novalidate x-data="recordForm" @input="touch" @change="touch" @submit="busy = true">
        @csrf
        @if ($model) @method('PUT') @endif

        @if ($errors->any())
            <div class="card p-4 text-sm error" role="alert"><p class="font-semibold mb-1">Проверь поля:</p><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
        @endif

        @if ($presets = $resource->presetPayload($model)) @include('admin.resource.presets') @endif {{-- A180 --}}

        @if (count($groups) > 2)
            <nav class="rec-nav admin-glass" aria-label="Разделы">
                @foreach (array_keys($groups) as $i => $group)
                    <a href="#sec-{{ $i }}" :class="cur === {{ $i }} && 'is-on'" @click.prevent="go({{ $i }})">{{ $group }}</a>
                @endforeach
            </nav>
        @endif

        @foreach ($groups as $group => $fields)
            <fieldset class="card rec-sec" id="sec-{{ $loop->index }}" data-sec="{{ $loop->index }}">
                <legend class="sr-only">{{ $group }}</legend>
                <p class="rec-sec-title" aria-hidden="true">{{ $group }}</p>
                <div class="grid sm:grid-cols-2 gap-4">
                    @foreach ($fields as $f)
                        @include('admin.resource.field', ['f' => $f, 'value' => $resource->value($model, $f, $defaults), 'resource' => $resource])
                    @endforeach
                </div>
            </fieldset>
        @endforeach

        <div class="rec-bar admin-glass">
            <p class="rec-state" :class="dirty && 'is-dirty'" aria-live="polite">
                <i></i><span x-text="dirty ? 'Есть несохранённые правки' : @js($model ? 'Всё сохранено' : 'Новая запись')">{{ $model ? 'Всё сохранено' : 'Новая запись' }}</span>
            </p>
            <a href="{{ route('admin.resource.index', $resource->key()) }}" class="btn btn-ghost !py-2 text-sm" @click="leaving = true">Отмена</a>
            @unless ($model)<button name="_then" value="new" class="btn btn-ghost !py-2 text-sm" title="Сохранить и добавить ещё одну" aria-label="Сохранить и добавить ещё одну"><span class="rec-long">Сохранить и ещё</span><span class="rec-short">И ещё</span></button>@endunless
            <button class="btn btn-primary !py-2 text-sm" :aria-busy="busy" :disabled="busy">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4']) Сохранить <kbd class="rec-kbd">⌘S</kbd></button>
        </div>
    </form>

    @if ($side)
        <aside class="rec-side">
            <section class="card rec-info">
                <dl>
                    <div><dt>ID</dt><dd class="tabular">{{ $model->getKey() }}</dd></div>
                    @if ($model->created_at)<div><dt>Создана</dt><dd title="{{ $model->created_at }}">{{ $model->created_at->translatedFormat('j M Y') }}</dd></div>@endif
                    @if ($model->updated_at)<div><dt>Изменена</dt><dd title="{{ $model->updated_at }}">{{ $model->updated_at->diffForHumans() }}</dd></div>@endif
                </dl>
                @if ($changes)
                    <p class="label mt-4 mb-2">Правки</p>
                    <ol class="rec-changes">
                        @foreach ($changes as $ch)
                            <li>
                                <p><b>{{ $ch['label'] }}</b> <span class="faint">{{ $ch['ago'] }}</span></p>
                                <p class="tabular"><s class="faint">{{ $ch['old'] }}</s> → {{ $ch['new'] }}</p>
                                <p class="faint text-xs">{{ $ch['source'] }}@if ($ch['who']) · {{ $ch['who'] }}@endif</p>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
            @if ($aside){!! $aside !!}@endif
        </aside>
    @endif
</div>

@if ($model && $resource->canDelete())
    <form method="POST" id="rec-delete" action="{{ route('admin.resource.destroy', [$resource->key(), $model->getKey()]) }}" onsubmit="return confirm('Удалить безвозвратно?')" hidden>
        @csrf @method('DELETE')
    </form>
@endif
@endsection
