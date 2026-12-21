{{-- A37 · Редактор публикации: слева — «лист» (заголовок, лид, текст на Tiptap — resources/js/editor.js),
     справа — публикация, обложка, рубрика, теги, связи с банками и продуктами (каскад), SEO, источник.
     Сохраняет общий ResourceController (store/update) → PostResource::saving()/saved(). --}}
@php
    $fields = collect($resource->fields($model))->keyBy('name');
    $v = fn (string $name) => old($name, $resource->value($model, $fields[$name], $defaults));
    $opts = fn (string $name) => $resource->options($fields[$name]['options']);
    $isNew = ! $model;
    $state = $model?->state() ?? 'draft';
    $links = old('links', $model ? $model->linkKeys() : []);
    $coverPath = $v('cover');
    $key = $resource->key();          // A42 · posts | pages — один редактор на двоих
    $isPage = $key === 'pages';
    $noun = $isPage ? ['Новая страница', 'Правка страницы', 'Страницы', 'Удалить страницу безвозвратно?', 'Удалить страницу'] : ['Новая публикация', 'Правка публикации', 'Публикации', 'Удалить публикацию безвозвратно? Комментарии и реакции тоже удалятся.', 'Удалить публикацию'];
@endphp
@extends('layouts.admin', ['title' => $isNew ? $noun[0] : $resource->title($model), 'crumbTail' => $isNew ? $noun[0] : $resource->title($model)]) {{-- A70 --}}

@section('content')
@php
    // A575 · Блоки для меню «/» и кнопки «Вставить» — один список на оба места: [id, название, подсказка, иконка, слова для поиска]
    $blocks = [
        ['p', 'Текст', '', 'text', 'абзац обычный paragraph'],
        ['h2', 'Раздел', 'попадает в оглавление', 'heading', 'заголовок h2 heading'],
        ['h3', 'Подраздел', '', 'heading', 'заголовок h3'],
        ['h4', 'Малый заголовок', '', 'heading', 'заголовок h4'],
        ['ul', 'Список', '', 'list', 'маркированный ul bullet list'],
        ['ol', 'Нумерованный список', '', 'list-ol', 'ol number list'],
        ['quote', 'Цитата', '', 'quote', 'quote blockquote'],
        ['image', 'Картинка', 'или перетащите файл в текст', 'image', 'фото изображение image photo'],
        ['gallery', 'Галерея', 'сетка, мозаика, слайдер', 'grid', 'фото картинки слайдер gallery'],
        ['table', 'Таблица', '', 'table', 'table'],
        ['product', 'Живая карточка', 'продукт с текущими цифрами или сравнение', 'box', 'карточка банк вклад карта пакет кредит сравнение уровень плюшка рейтинг embed product compare'],
        ['youtube', 'Видео YouTube', '', 'video', 'видео ютуб youtube video'],
        ['info', 'Врезка: справка', '', 'tone:var(--brand-1):i', 'callout врезка info'],
        ['tip', 'Врезка: совет', '', 'tone:var(--ok):✓', 'callout врезка tip'],
        ['warn', 'Врезка: внимание', '', 'tone:var(--warn):!', 'callout врезка warn'],
        ['money', 'Врезка: про деньги', '', 'tone:var(--brand-2):'.currency_symbol(), 'callout врезка money деньги'],
        ['details', 'Спойлер', 'вопрос и ответ, на сайте свёрнут', 'spoiler', 'спойлер вопрос ответ faq details аккордеон свернуть'], // A576
        ['columns', 'Колонки', 'две или три рядом, на телефоне — друг под другом', 'cols-even', 'колонки столбцы columns рядом'], // A577
        ['button', 'Кнопка', 'ссылка заметной кнопкой', 'link', 'кнопка button cta ссылка призыв'],
        ['hr', 'Разделитель', '', 'hr', 'линия hr divider'],
        ['code', 'Код', '', 'code', 'code'],
    ];
    $blockIcon = function (string $icon): string {
        if (str_starts_with($icon, 'tone:')) {
            [, $color, $sym] = explode(':', $icon, 3);
            return '<span class="ed-tone" style="background: '.$color.'">'.e($sym).'</span>';
        }
        return view('partials.icon', ['i' => $icon, 'c' => 'w-4 h-4'])->render();
    };
    $ico = fn (string $i, string $c = 'w-4 h-4') => view('partials.icon', ['i' => $i, 'c' => $c])->render();
    // A576 · значки для меню правой кнопки (собирается в JS)
    $cmIcons = collect(['plus', 'move-up', 'move-down', 'copy', 'trash', 'eye', 'caption', 'upload', 'external', 'image', 'bold', 'italic', 'underline', 'strike', 'highlight', 'code', 'sup', 'sub', 'link', 'eraser',
        'align-left', 'align-center', 'align-right', 'row-up', 'row-down', 'col-left', 'col-right', 'head-row', 'col-head', 'merge', 'cols-even', 'select-all', 'row-del', 'col-del', 'scissors', 'paste', 'pen'])
        ->mapWithKeys(fn ($i) => [$i => $ico($i)])->all();
@endphp
<form method="POST" enctype="multipart/form-data" novalidate x-ref="form" data-post-editor
      action="{{ $isNew ? route('admin.resource.store', $key) : route('admin.resource.update', [$key, $model->id]) }}"
      x-data="postEditor(@js([
          'title' => $v('title'), 'lead' => $v('lead'), 'slug' => $v('slug'), 'seoTitle' => $v('seo_title'), 'seoDescription' => $v('seo_description'),
          'cover' => $coverPath, 'coverUrl' => $coverPath ? (\Illuminate\Support\Str::startsWith($coverPath, ['http://', 'https://']) ? $coverPath : asset(ltrim($coverPath, '/'))) : '',
          'links' => array_values((array) $links),
          'draftKey' => 'banq.'.($isPage ? 'page' : 'post').'.'.($model?->id ?? 'new'), 'updatedAt' => $model?->updated_at?->timestamp ?? 0,
          'uploadUrl' => route('admin.blog.upload'), 'lookupUrl' => route('admin.blog.lookup'), 'embedUrl' => route('admin.blog.embed'),
          'icons' => $cmIcons,
          'blocks' => array_map(fn ($b) => ['id' => $b[0], 'keys' => mb_strtolower($b[1].' '.$b[4])], $blocks),
      ]))"
      :class="focus && 'ed-focus'" class="ed">
    @csrf
    @unless ($isNew) @method('PUT') @endunless
    <input type="hidden" name="_action" x-ref="action" value="">
    <h1 class="sr-only">{{ $isNew ? $noun[0] : $noun[1] }}</h1>

    {{-- A575 · Липкая полоса: где я, сохранено ли, главные кнопки. Всегда под рукой, и на телефоне тоже --}}
    <div class="ed-bar">
        <a href="{{ route('admin.resource.index', $key) }}" class="ed-icon" title="{{ $noun[2] }}" aria-label="{{ $noun[2] }}">{!! $ico('back') !!}</a>
        <span class="chip status-{{ ['draft' => 'pending', 'scheduled' => 'pending', 'published' => 'approved'][$state] }}"><span class="status-dot"></span>{{ $model?->stateLabel() ?? 'Черновик' }}</span>
        <span class="ed-status" :class="dirty && !saving ? 'is-dirty' : 'is-saved'" :title="$el.textContent.trim()"><i></i><span x-text="saving ? 'Сохраняю…' : (dirty ? 'Не сохранено' : @js($model ? 'Сохранено '.$model->updated_at->diffForHumans() : 'Новый'))"></span></span>
        <span class="flex-1"></span>
        @if ($model)<a href="{{ $resource->publicUrl($model) }}" target="_blank" class="ed-icon" title="{{ $model->isPublished() ? 'Открыть на сайте' : 'Предпросмотр' }}" aria-label="{{ $model->isPublished() ? 'Открыть на сайте' : 'Предпросмотр' }}">{!! $ico('eye') !!}</a>@endif
        <button type="button" class="ed-icon hidden lg:inline-grid" @click="focus = !focus" :class="focus && 'is-on'" :title="focus ? 'Показать настройки' : 'Только текст'" aria-label="Режим фокуса">{!! $ico('maximize') !!}</button>
        @if ($state === 'published')
            <button type="button" class="btn btn-primary ed-main" @click="submit()">{!! $ico('check') !!} <span>Обновить</span></button>
        @else
            <button type="button" class="btn btn-ghost ed-save" @click="submit('draft')" title="Сохранить черновик · Ctrl+S" aria-label="Сохранить черновик">{!! $ico('save') !!} <span class="lbl">Сохранить</span></button>
            <button type="button" class="btn btn-brand ed-main" @click="submit('publish')">{!! $ico('send') !!} <span>{{ $state === 'scheduled' ? 'В расписание' : 'Опубликовать' }}</span></button>
        @endif
    </div>

    @if ($errors->any())
        <div class="card p-4 text-sm error" role="alert"><p class="font-semibold mb-1">Проверь поля:</p><ul class="list-disc pl-5">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
    @endif

    {{-- Найден несохранённый черновик в браузере --}}
    <div class="card p-4 flex flex-wrap items-center gap-3 text-sm" x-show="draftFound" x-cloak style="background: color-mix(in oklab, var(--warn) 12%, var(--card))">
        {!! $ico('history', 'w-5 h-5') !!}
        <span class="flex-1 min-w-[12rem]"><b>В этом браузере есть несохранённая версия</b>, новее сохранённой.</span>
        <button type="button" class="btn btn-primary !py-1.5 text-sm" @click="restoreDraft()">Восстановить</button>
        <button type="button" class="btn btn-ghost !py-1.5 text-sm" @click="dropDraft()">Удалить</button>
    </div>

    <div class="ed-shell">
        {{-- ===== Лист ===== --}}
        <div class="card ed-paper min-w-0" x-ref="paper">
            <div class="ed-head">
                <textarea name="title" x-ref="title" x-model="title" rows="1" class="ed-title" placeholder="Заголовок" maxlength="200" @input="grow($el)" @keydown.enter.prevent="$refs.lead.focus()" aria-label="Заголовок" required></textarea>
                <textarea name="lead" x-ref="lead" x-model="lead" rows="1" class="ed-lead" placeholder="Лид: ради чего читать" maxlength="400" @input="grow($el)" @keydown.enter.prevent="$refs.body.querySelector('.ProseMirror')?.focus()" aria-label="Лид"></textarea>
            </div>

            {{-- Тулбар: только частое. Остальное — в «Вставить», в меню «/» и в панелях у выделения, таблицы, картинки --}}
            <div class="ed-toolbar" x-ref="toolbar" :class="htmlMode && 'is-off'" role="toolbar" aria-label="Форматирование" @click.outside="['block', 'insert'].includes(menu) && (menu = null)">{{-- A576 · было и 'keys': щелчок по «Клавишам» внизу листа — «снаружи» тулбара, меню закрывалось сразу после открытия --}}
                <div class="ed-dd">
                    <button type="button" class="ed-btn ed-btn-text" @click="menu = menu === 'block' ? null : 'block'" :aria-expanded="menu === 'block'"><span x-text="blockLabel()">Текст</span>{!! $ico('down', 'w-3.5 h-3.5') !!}</button>
                    <div class="ed-menu" x-show="menu === 'block'" x-cloak x-transition.origin.top.left>
                        <button type="button" @click="setBlock('p')" :class="is('paragraph') && 'is-active'"><b class="ed-k">¶</b><span>Текст</span></button>
                        <button type="button" @click="setBlock(2)" :class="is('heading', { level: 2 }) && 'is-active'"><b class="ed-k">H2</b><span>Раздел<span class="hint">попадает в оглавление</span></span></button>
                        <button type="button" @click="setBlock(3)" :class="is('heading', { level: 3 }) && 'is-active'"><b class="ed-k">H3</b><span>Подраздел</span></button>
                        <button type="button" @click="setBlock(4)" :class="is('heading', { level: 4 }) && 'is-active'"><b class="ed-k">H4</b><span>Малый заголовок</span></button>
                        <button type="button" @click="setBlock('code')" :class="is('codeBlock') && 'is-active'"><b class="ed-k">{ }</b><span>Код</span></button>
                    </div>
                </div>
                <span class="sep"></span>
                <button type="button" class="ed-btn" :class="is('bold') && 'is-on'" @click="run(c => c.toggleBold())" title="Жирный · Ctrl+B" aria-label="Жирный">{!! $ico('bold') !!}</button>
                <button type="button" class="ed-btn" :class="is('italic') && 'is-on'" @click="run(c => c.toggleItalic())" title="Курсив · Ctrl+I" aria-label="Курсив">{!! $ico('italic') !!}</button>
                <button type="button" class="ed-btn max-sm:hidden" :class="is('underline') && 'is-on'" @click="run(c => c.toggleUnderline())" title="Подчёркнутый · Ctrl+U" aria-label="Подчёркнутый">{!! $ico('underline') !!}</button>
                <button type="button" class="ed-btn max-sm:hidden" :class="is('strike') && 'is-on'" @click="run(c => c.toggleStrike())" title="Зачёркнутый" aria-label="Зачёркнутый">{!! $ico('strike') !!}</button>
                <button type="button" class="ed-btn max-sm:hidden" :class="is('highlight') && 'is-on'" @click="run(c => c.toggleHighlight())" title="Маркер" aria-label="Маркер">{!! $ico('highlight') !!}</button>
                <button type="button" class="ed-btn" :class="is('link') && 'is-on'" @click="openLink()" title="Ссылка · Ctrl+K" aria-label="Ссылка">{!! $ico('link') !!}</button>
                <span class="sep"></span>
                <button type="button" class="ed-btn" :class="is('bulletList') && 'is-on'" @click="run(c => c.toggleBulletList())" title="Список" aria-label="Список">{!! $ico('list') !!}</button>
                <button type="button" class="ed-btn" :class="is('orderedList') && 'is-on'" @click="run(c => c.toggleOrderedList())" title="Нумерованный список" aria-label="Нумерованный список">{!! $ico('list-ol') !!}</button>
                <button type="button" class="ed-btn max-sm:hidden" :class="is('blockquote') && 'is-on'" @click="run(c => c.toggleBlockquote())" title="Цитата" aria-label="Цитата">{!! $ico('quote') !!}</button>
                <span class="sep"></span>
                <button type="button" class="ed-btn ed-img" @click="pickImage()" :disabled="uploading" title="Картинка. Можно перетащить или вставить из буфера" aria-label="Картинка">
                    <span x-show="!uploading">{!! $ico('image') !!}</span><span x-show="uploading" x-cloak class="dot-loader"><i></i><i></i><i></i></span>
                </button>
                <div class="ed-dd">
                    <button type="button" class="ed-btn ed-btn-text" @click="menu = menu === 'insert' ? null : 'insert'" :aria-expanded="menu === 'insert'" title="Вставить блок · «/» в тексте" aria-label="Вставить блок">{!! $ico('plus') !!}<span class="max-sm:hidden">Вставить</span></button>
                    <div class="ed-menu is-grid" x-show="menu === 'insert'" x-cloak x-transition.origin.top.left>
                        @foreach ($blocks as [$id, $label, $hint, $icon])
                            <button type="button" @click="insertBlock('{{ $id }}')" x-show="blockList().includes('{{ $id }}')"><span class="ed-ic">{!! $blockIcon($icon) !!}</span><span>{{ $label }}@if ($hint)<span class="hint">{{ $hint }}</span>@endif</span></button>
                        @endforeach
                    </div>
                </div>
                <span class="flex-1"></span>
                <button type="button" class="ed-btn" @click="run(c => c.undo())" :disabled="!can(c => c.undo())" title="Отменить · Ctrl+Z" aria-label="Отменить">{!! $ico('undo') !!}</button>
                <button type="button" class="ed-btn max-sm:hidden" @click="run(c => c.redo())" :disabled="!can(c => c.redo())" title="Вернуть · Ctrl+Shift+Z" aria-label="Вернуть">{!! $ico('redo') !!}</button>
                <input type="file" accept="image/*" class="hidden" x-ref="imageFile" @change="uploadImage($event.target.files[0]); $event.target.value = ''">
                <input type="file" accept="image/*" multiple class="hidden" x-ref="galleryFiles" @change="insertGallery($event.target.files); $event.target.value = ''">
                {{-- A578 · поиск с заменой: Ctrl+F / Ctrl+H в тексте, «Найти» внизу листа --}}
                <div class="ed-find" x-show="find" x-cloak @keydown.escape.stop.prevent="closeFind()" @keydown="($event.metaKey || $event.ctrlKey) && ['KeyF', 'KeyH'].includes($event.code) && ($event.preventDefault(), openFind($event.code === 'KeyH'))">
                    <label class="ed-find-field">{!! $ico('search') !!}<input type="text" x-ref="findQ" placeholder="Найти в тексте" aria-label="Найти в тексте" :value="find?.q" @input="find.q = $event.target.value; findRun(0, true)" @keydown.enter.prevent="findStep($event.shiftKey ? -1 : 1)"><span class="ed-find-n tabular" x-text="find?.q ? (findN ? (findI + 1) + ' из ' + findN : 'нет') : ''"></span></label>
                    <button type="button" class="ed-btn" @click="findStep(-1)" :disabled="!findN" title="Предыдущее · Shift+Enter" aria-label="Предыдущее">{!! $ico('move-up') !!}</button>
                    <button type="button" class="ed-btn" @click="findStep(1)" :disabled="!findN" title="Следующее · Enter" aria-label="Следующее">{!! $ico('move-down') !!}</button>
                    <button type="button" class="ed-btn" :class="find?.replace && 'is-on'" @click="find.replace = !find.replace; find.replace && $nextTick(() => $refs.findR.focus())" title="Заменить · Ctrl+H" aria-label="Заменить" :aria-expanded="!!find?.replace">{!! $ico('replace') !!}</button>
                    <button type="button" class="ed-btn" @click="closeFind()" title="Закрыть · Esc" aria-label="Закрыть поиск">{!! $ico('x') !!}</button>
                    <div class="ed-find-row" x-show="find?.replace">
                        <label class="ed-find-field"><input type="text" x-ref="findR" placeholder="Заменить на" aria-label="Заменить на" :value="find?.r" @input="find.r = $event.target.value" @keydown.enter.prevent="$event.metaKey || $event.ctrlKey ? replaceAll() : replaceOne()"></label>
                        <button type="button" class="ed-btn ed-btn-text" @click="replaceOne()" :disabled="!findN">Заменить</button>
                        <button type="button" class="ed-btn ed-btn-text" @click="replaceAll()" :disabled="!findN" title="Ctrl+Enter">Все</button>
                    </div>
                </div>
                <input type="file" accept="image/*" class="hidden" x-ref="replaceFile" @change="replaceImage($event.target.files[0]); $event.target.value = ''">
            </div>

            <div class="ed-body" x-ref="body" x-show="!htmlMode"></div>
            <div class="ed-body" x-show="htmlMode" x-cloak><textarea class="ed-html" x-model="htmlText" spellcheck="false" aria-label="HTML-код" @input="markDirty(); grow($el)"></textarea></div>
            <input type="hidden" name="body" x-ref="input" value="{{ $v('body') }}">

            <div class="ed-foot">
                <span class="tabular"><b x-text="words">0</b> слов</span>
                <span class="tabular max-sm:hidden"><b x-text="chars">0</b> знаков</span>
                <span class="tabular"><b x-text="minutes">1</b> мин чтения</span>
                {{-- A577 · правка HTML-кода, как «Редактор кода» в WordPress --}}
                <button type="button" class="ed-btn ed-btn-text ml-auto" :class="htmlMode && 'is-on'" @click="toggleHtml()" title="Править HTML-код" aria-label="HTML-код">{!! $ico('code') !!}<span class="max-sm:hidden">HTML</span></button>
                <button type="button" class="ed-btn ed-btn-text" :class="find && 'is-on'" @click="find ? closeFind() : openFind()" title="Найти и заменить · Ctrl+F" aria-label="Найти и заменить">{!! $ico('search') !!}<span class="max-sm:hidden">Найти</span></button>{{-- A578 --}}
                {{-- A576 · структура: заголовки по порядку, щелчок — к разделу --}}
                <div class="ed-dd" @click.outside="menu === 'outline' && (menu = null)">
                    <button type="button" class="ed-btn ed-btn-text" :class="menu === 'outline' && 'is-on'" @click="openOutline()" title="Структура: разделы статьи" aria-label="Структура">{!! $ico('outline') !!}<span class="max-sm:hidden">Структура</span></button>
                    <div class="ed-menu ed-keys ed-outline" x-show="menu === 'outline'" x-cloak x-transition.origin.bottom.right>
                        <p class="ed-pop-title">Структура</p>
                        <template x-for="h in outline" :key="h.pos">
                            <button type="button" @click="goTo(h.pos)" :style="`padding-left: ${(h.level - 2) * 16 + 8}px`" :class="!h.text && 'is-empty'"><b class="ed-k" x-text="'H' + h.level"></b><span class="truncate" x-text="h.text || 'Пустой заголовок'"></span></button>
                        </template>
                        <p class="ed-pop-hint" x-show="!outline.length">Заголовков нет. Разделы (H2) попадают в оглавление статьи: «/» → Раздел.</p>
                    </div>
                </div>
                <div class="ed-dd max-sm:hidden" @click.outside="menu === 'keys' && (menu = null)">{{-- A578 · на телефоне клавиш нет — место «Найти» --}}
                    <button type="button" class="ed-btn" :class="menu === 'keys' && 'is-on'" @click="menu = menu === 'keys' ? null : 'keys'" title="Клавиши" aria-label="Клавиши">{!! $ico('keyboard') !!}</button>
                    <div class="ed-menu ed-keys" x-show="menu === 'keys'" x-cloak x-transition.origin.bottom.right>
                        <dl>
                            <dt><kbd>/</kbd></dt><dd>вставить блок</dd>
                            <dt>Правый щелчок</dt><dd>инструменты текста, таблицы, картинки</dd>
                            <dt><kbd>Shift</kbd> + правый</dt><dd>меню браузера, орфография</dd>
                            <dt><kbd>Ctrl</kbd> <kbd>K</kbd></dt><dd>ссылка</dd>
                            <dt><kbd>Ctrl</kbd> <kbd>B</kbd> · <kbd>I</kbd> · <kbd>U</kbd></dt><dd>жирный, курсив, подчёркнутый</dd>
                            <dt><kbd>##</kbd> <kbd>###</kbd></dt><dd>раздел, подраздел</dd>
                            <dt><kbd>-</kbd> · <kbd>1.</kbd> · <kbd>&gt;</kbd></dt><dd>список, нумерованный, цитата</dd>
                            <dt><kbd>Tab</kbd></dt><dd>в таблице: следующая ячейка, в конце — новая строка</dd>
                            <dt><kbd>Alt</kbd> <kbd>Shift</kbd> <kbd>↑</kbd> <kbd>↓</kbd></dt><dd>переставить абзац, таблицу, картинку</dd>
                            <dt><kbd>Ctrl</kbd> <kbd>Shift</kbd> <kbd>D</kbd></dt><dd>повторить блок</dd>
                            <dt><kbd>Ctrl</kbd> <kbd>Shift</kbd> <kbd>L</kbd> · <kbd>E</kbd> · <kbd>R</kbd></dt><dd>влево, по центру, вправо</dd>
                            <dt><kbd>Ctrl</kbd> <kbd>F</kbd> · <kbd>H</kbd></dt><dd>найти, найти и заменить</dd>
                            <dt><kbd>Ctrl</kbd> <kbd>S</kbd></dt><dd>сохранить</dd>
                        </dl>
                    </div>
                </div>
            </div>

            {{-- ===== A575 · Плавающие панели листа ===== --}}
            {{-- «+» у пустой строки: открывает то же меню, что и «/» --}}
            <button type="button" class="ed-plus" x-show="plusY !== null" x-cloak :style="`top: ${plusY}px; left: ${plusX}px`" @mousedown.prevent @click="plus()" title="Вставить блок" aria-label="Вставить блок">{!! $ico('plus') !!}</button>
            {{-- A578 · ручка блока: тянуть — переставить, щелчок — меню блока (то же, что правый щелчок) --}}
            <button type="button" class="ed-grip" x-show="grip" x-cloak :style="grip && `top: ${grip.y}px; left: ${grip.x}px`" draggable="true" @dragstart="gripStart($event)" @dragend="gripEnd()" @click="gripMenu()" title="Тяните — переставить блок. Щелчок — меню блока" aria-label="Переставить блок или открыть его меню">{!! $ico('grip', 'w-[18px] h-[18px]') !!}</button>

            {{-- Меню «/» --}}
            <div class="ed-float ed-slash" x-show="slash" x-cloak :class="slash && !slash.below && 'is-up'" :style="slash && `left: ${slash.x}px; top: ${slash.y}px`" role="listbox" aria-label="Вставить блок" @mousedown.prevent>
                @foreach ($blocks as [$id, $label, $hint, $icon])
                    <button type="button" role="option" x-show="slash?.list.includes('{{ $id }}')" :class="slash?.list[slashI] === '{{ $id }}' && 'is-active'" @mouseenter="slashI = slash.list.indexOf('{{ $id }}')" @click="insertBlock('{{ $id }}')"><span class="ed-ic">{!! $blockIcon($icon) !!}</span><span>{{ $label }}@if ($hint)<span class="hint">{{ $hint }}</span>@endif</span></button>
                @endforeach
            </div>

            {{-- Выбор у курсора: размер таблицы, продукт, видео --}}
            <div class="ed-float ed-pop" x-show="pop" x-cloak :style="pop && `left: ${pop.x}px; top: ${pop.y}px`" @click.outside="pop = null">
                <div x-show="pop?.kind === 'table'" class="ed-grid-pick" @mouseleave="gridR = 3; gridC = 3">
                    <p class="ed-pop-title">Таблица <b class="tabular" x-text="`${gridR} × ${gridC}`"></b></p>
                    <div class="ed-grid" style="--cols: 8" x-ref="pop_table" tabindex="-1">
                        <template x-for="n in 48" :key="n">
                            <button type="button" :class="Math.ceil(n / 8) <= gridR && ((n - 1) % 8) + 1 <= gridC && 'is-on'" @mouseenter="gridR = Math.ceil(n / 8); gridC = ((n - 1) % 8) + 1" @click="insertTable(Math.ceil(n / 8), ((n - 1) % 8) + 1)" :aria-label="`${Math.ceil(n / 8)} × ${((n - 1) % 8) + 1}`"></button>
                        </template>
                    </div>
                    <p class="ed-pop-hint">Первая строка — шапка. Строки и столбцы добавляются потом.</p>
                </div>
                {{-- A578 · Живая карточка: вид продукта (без запроса — всё, что есть), поиск, вид вставки: строка, карточка или сравнение 2–4 --}}
                <div x-show="pop?.kind === 'embed'" class="ed-embed-pick">
                    <div class="ed-seg" role="radiogroup" aria-label="Вид вставки">
                        @foreach (['row' => 'Строка', 'card' => 'Карточка', 'compare' => 'Сравнение'] as $vk => $vl)
                            <button type="button" role="radio" :aria-checked="embedView === '{{ $vk }}'" :class="embedView === '{{ $vk }}' && 'is-on'" @click="embedView = '{{ $vk }}'">{{ $vl }}</button>
                        @endforeach
                    </div>
                    <input x-ref="pop_embed" x-model="embedQ" @input.debounce.250ms="embedSearch()" @keydown.enter.prevent="embedItems[0] && pickEmbed(embedItems[0])" class="input !py-2 text-sm" :placeholder="embedType ? 'Название или банк…' : 'Банк, вклад, карта, кредит…'">
                    <div class="ed-tabs" role="tablist" aria-label="Вид продукта">
                        @foreach (\App\Support\Blog\EmbedCard::TYPES as $t)
                            <button type="button" role="tab" :aria-selected="embedType === '{{ $t }}'" :class="embedType === '{{ $t }}' && 'is-on'" @click="embedTab('{{ $t }}')">{{ \App\Models\Post::LINK_LABELS[$t] }}</button>
                        @endforeach
                    </div>
                    <div class="ed-results">
                        <template x-for="it in embedItems" :key="it.key">
                            <button type="button" @click="pickEmbed(it)" :class="embedPick.includes(it.key) && 'is-picked'">
                                <span class="ed-check" x-show="embedView === 'compare'" aria-hidden="true"></span>
                                <span class="chip !py-0 !text-[0.68rem] shrink-0" x-text="it.label"></span><span class="min-w-0"><b class="block truncate" x-text="it.title"></b><span class="hint truncate" x-text="it.sub"></span></span>
                            </button>
                        </template>
                    </div>
                    <p class="ed-pop-hint" x-show="!embedItems.length && !embedBusy" x-text="embedQ.trim().length >= 2 ? 'Ничего не нашлось. Попробуйте название банка или выберите вид продукта.' : 'Выберите вид продукта или начните вводить название. Цифры в карточке обновляются сами, продукт попадёт в «О ком материал».'"></p>
                    <div class="ed-pick-bar" x-show="embedView === 'compare'">
                        <span class="text-sm muted" x-text="`Выбрано ${embedPick.length} из 4`"></span>
                        <button type="button" class="btn btn-primary !py-1.5 text-sm" :disabled="embedPick.length < 2" @click="insertCompare()" x-text="_comparePos != null ? 'Обновить сравнение' : 'Вставить сравнение'">Вставить сравнение</button>
                    </div>
                </div>
                <div x-show="pop?.kind === 'youtube'" class="flex gap-2">
                    <input x-ref="pop_youtube" x-model="ytUrl" class="input !py-2 text-sm flex-1" placeholder="Ссылка на ролик YouTube" @keydown.enter.prevent="insertYoutube()">
                    <button type="button" class="btn btn-primary !py-2 text-sm" @click="insertYoutube()">Вставить</button>
                </div>
            </div>

            {{-- Панель у выделения: формат; у ссылки: адрес; правка ссылки с поиском по сайту --}}
            <div class="ed-float ed-bubble" x-show="bubble && !menu && !cm" x-cloak :class="bubble && (bubble.kind === 'format' ? (bubble.below ? 'is-center' : 'is-center is-up') : '')" :style="bubble && `left: ${bubble.x}px; top: ${bubble.y}px`"
                 @click.outside="bubble?.kind === 'edit' && (bubble = null)">
                <div x-show="bubble?.kind === 'format'" class="ed-row" @mousedown.prevent>
                    <button type="button" class="ed-btn" :class="is('bold') && 'is-on'" @click="run(c => c.toggleBold())" title="Жирный" aria-label="Жирный">{!! $ico('bold') !!}</button>
                    <button type="button" class="ed-btn" :class="is('italic') && 'is-on'" @click="run(c => c.toggleItalic())" title="Курсив" aria-label="Курсив">{!! $ico('italic') !!}</button>
                    <button type="button" class="ed-btn" :class="is('underline') && 'is-on'" @click="run(c => c.toggleUnderline())" title="Подчёркнутый" aria-label="Подчёркнутый">{!! $ico('underline') !!}</button>
                    <button type="button" class="ed-btn" :class="is('strike') && 'is-on'" @click="run(c => c.toggleStrike())" title="Зачёркнутый" aria-label="Зачёркнутый">{!! $ico('strike') !!}</button>
                    <button type="button" class="ed-btn" :class="is('highlight') && 'is-on'" @click="run(c => c.toggleHighlight())" title="Маркер" aria-label="Маркер">{!! $ico('highlight') !!}</button>
                    <button type="button" class="ed-btn" :class="is('code') && 'is-on'" @click="run(c => c.toggleCode())" title="Код в строке" aria-label="Код в строке">{!! $ico('code') !!}</button>
                    <button type="button" class="ed-btn" @click="run(c => c.unsetAllMarks())" title="Убрать оформление" aria-label="Убрать оформление">{!! $ico('eraser') !!}</button>
                    <span class="sep"></span>
                    <button type="button" class="ed-btn ed-btn-text" :class="is('link') && 'is-on'" @click="openLink()" title="Ссылка · Ctrl+K" aria-label="Ссылка">{!! $ico('link') !!}<span>Ссылка</span></button>
                </div>
                <div x-show="bubble?.kind === 'link'" class="ed-row" @mousedown.prevent>
                    <a :href="linkHref" target="_blank" rel="noopener" class="ed-href" x-text="linkHref" title="Открыть в новой вкладке"></a>
                    <button type="button" class="ed-btn ed-btn-text" :class="isButton() && 'is-on'" @click="toggleButton()" title="Показать ссылку кнопкой" aria-label="Ссылка-кнопка">Кнопка</button>
                    <button type="button" class="ed-btn" @click="openLink()" title="Изменить" aria-label="Изменить ссылку">{!! $ico('pen') !!}</button>
                    <button type="button" class="ed-btn" @click="unlink()" title="Убрать ссылку" aria-label="Убрать ссылку">{!! $ico('unlink') !!}</button>
                </div>
                <div x-show="bubble?.kind === 'edit'" class="ed-linkedit">
                    <div class="flex gap-2">
                        <input x-ref="linkInput" x-model="linkUrl" @input.debounce.200ms="linkSearch()" @keydown.enter.prevent="linkEnter()" @keydown.down.prevent="linkMove(1)" @keydown.up.prevent="linkMove(-1)" @keydown.escape.prevent.stop="bubble = null; run(c => c)" class="input !py-2 text-sm flex-1" placeholder="Адрес или поиск по сайту" aria-label="Ссылка">
                        <button type="button" class="btn btn-primary !py-2 !px-3 text-sm" @click="linkEnter()" aria-label="Готово">{!! $ico('check') !!}</button>
                    </div>
                    <div class="ed-results" x-show="linkResults.length">
                        <template x-for="(it, i) in linkResults" :key="it.key">
                            <button type="button" @click="pickLink(it)" :class="i === linkI && 'is-active'" @mouseenter="linkI = i"><span class="chip !py-0 !text-[0.68rem] shrink-0" x-text="it.label"></span><span class="min-w-0"><b class="block truncate" x-text="it.title"></b><span class="hint truncate" x-text="it.url || ('#' + slugify(it.title))"></span></span></button>
                        </template>
                    </div>
                    <button type="button" class="ed-unlink" x-show="is('link')" @click="unlink(); bubble = null">{!! $ico('unlink', 'w-3.5 h-3.5') !!} Убрать ссылку</button>
                </div>
            </div>


            {{-- A576 · Меню правой кнопки: инструменты того, на чём щёлкнули --}}
            <div class="ed-float ed-cm" x-show="cm" x-cloak :style="cm && `left: ${cm.x}px; top: ${cm.y}px`" role="menu" aria-label="Инструменты" @mousedown.prevent @click.outside="cm = null" @contextmenu.prevent>
                <template x-for="(g, gi) in cm?.groups || []" :key="gi">
                    <div class="ed-cm-group" :class="{ 'is-row': g.row, 'is-text': g.row === 'text', 'is-swatch': g.row === 'swatch', 'is-cols': g.cols }">
                        <p class="ed-cm-title" x-show="g.title" x-text="g.title"></p>
                        <div class="ed-cm-items">
                            <template x-for="it in g.items" :key="it.id">
                                <button type="button" role="menuitem" @click="cmDo(it)" :disabled="it.disabled" :class="{ 'is-on': it.on, 'is-bad': it.bad }" :title="['icon', 'swatch'].includes(g.row) ? it.label + (it.kbd ? ' · ' + it.kbd : '') : null" :aria-label="it.label">
                                    <span class="ed-cm-ic" x-show="it.icon" x-html="cfgIcon(it.icon)"></span>
                                    <span class="ed-sw" x-show="it.sw" :class="it.mk && 'is-mark'" :data-sw="it.sw"></span>
                                    <span class="ed-cm-label" x-text="it.label"></span>
                                    <kbd x-show="it.kbd && !g.row" x-text="it.kbd"></kbd>
                                </button>
                            </template>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Панель над блоком: таблица, картинка, вставка --}}
            <div class="ed-float ed-ctx" x-show="bar && !menu && !pop && !slash && !cm" x-cloak :style="bar && `left: ${bar.x}px; top: ${bar.y}px; max-width: ${bar.mw}px`">
                <div x-show="bar?.kind === 'table'" class="ed-row" @mousedown.prevent>
                    <span class="ed-ctx-label">Строка</span>
                    <button type="button" class="ed-btn" @click="run(c => c.addRowBefore())" title="Строка выше" aria-label="Строка выше">{!! $ico('row-up') !!}</button>
                    <button type="button" class="ed-btn" @click="run(c => c.addRowAfter())" title="Строка ниже" aria-label="Строка ниже">{!! $ico('row-down') !!}</button>
                    <button type="button" class="ed-btn is-bad" @click="run(c => c.deleteRow())" title="Удалить строку" aria-label="Удалить строку">{!! $ico('row-del') !!}</button>
                    <span class="sep"></span>
                    <span class="ed-ctx-label">Столбец</span>
                    <button type="button" class="ed-btn" @click="run(c => c.addColumnBefore())" title="Столбец слева" aria-label="Столбец слева">{!! $ico('col-left') !!}</button>
                    <button type="button" class="ed-btn" @click="run(c => c.addColumnAfter())" title="Столбец справа" aria-label="Столбец справа">{!! $ico('col-right') !!}</button>
                    <button type="button" class="ed-btn is-bad" @click="run(c => c.deleteColumn())" title="Удалить столбец" aria-label="Удалить столбец">{!! $ico('col-del') !!}</button>
                    <span class="sep"></span>
                    <button type="button" class="ed-btn" :class="headerOn && 'is-on'" @click="run(c => c.toggleHeaderRow())" title="Шапка таблицы" aria-label="Шапка таблицы">{!! $ico('head-row') !!}</button>
                    <button type="button" class="ed-btn" @click="run(c => c.mergeOrSplit())" :disabled="!can(c => c.mergeOrSplit())" title="Объединить выделенные ячейки или разделить" aria-label="Объединить или разделить ячейки">{!! $ico('merge') !!}</button>
                    <span class="sep"></span>
                    <button type="button" class="ed-btn" :class="cellAlign === 'left' && 'is-on'" @click="cellAlignSet('left')" title="По левому краю" aria-label="По левому краю">{!! $ico('align-left') !!}</button>
                    <button type="button" class="ed-btn" :class="cellAlign === 'center' && 'is-on'" @click="cellAlignSet('center')" title="По центру" aria-label="По центру">{!! $ico('align-center') !!}</button>
                    <button type="button" class="ed-btn" :class="cellAlign === 'right' && 'is-on'" @click="cellAlignSet('right')" title="По правому краю" aria-label="По правому краю">{!! $ico('align-right') !!}</button>
                    <span class="sep"></span>
                    <button type="button" class="ed-btn" @click="selectTable()" title="Выделить всю таблицу: формат ляжет на все ячейки" aria-label="Выделить всю таблицу">{!! $ico('select-all') !!}</button>
                    <button type="button" class="ed-btn is-bad" @click="run(c => c.deleteTable())" title="Удалить таблицу" aria-label="Удалить таблицу">{!! $ico('trash') !!}</button>
                </div>
                <div x-show="bar?.kind === 'image' || bar?.kind === 'figureImage'" class="ed-row">
                    <input x-model="imgAlt" @input="setAlt()" @keydown.enter.prevent="run(c => c)" class="ed-alt" placeholder="Что на картинке" aria-label="Описание картинки" maxlength="200">
                    <button type="button" class="ed-btn ed-btn-text" :class="bar?.kind === 'figureImage' && 'is-on'" @mousedown.prevent @click="toggleCaption()" title="Подпись под картинкой" aria-label="Подпись">{!! $ico('caption') !!}<span class="max-sm:hidden">Подпись</span></button>
                    <span class="sep"></span>
                    <button type="button" class="ed-btn ed-btn-text" :class="!bar?.size && 'is-on'" @mousedown.prevent @click="imgLayout('size:')" title="Во всю колонку" aria-label="Во всю колонку">1/1</button>
                    <button type="button" class="ed-btn ed-btn-text" :class="bar?.size === 'm' && 'is-on'" @mousedown.prevent @click="imgLayout('size:m')" title="Половина колонки" aria-label="Половина">1/2</button>
                    <button type="button" class="ed-btn ed-btn-text" :class="bar?.size === 's' && 'is-on'" @mousedown.prevent @click="imgLayout('size:s')" title="Треть колонки" aria-label="Треть">1/3</button>
                    <button type="button" class="ed-btn max-sm:hidden" :class="bar?.align === 'left' && 'is-on'" @mousedown.prevent @click="imgLayout(bar?.align === 'left' ? 'float:' : 'float:left')" title="Слева, текст обтекает" aria-label="Обтекание слева">{!! $ico('align-left') !!}</button>
                    <button type="button" class="ed-btn max-sm:hidden" :class="bar?.align === 'right' && 'is-on'" @mousedown.prevent @click="imgLayout(bar?.align === 'right' ? 'float:' : 'float:right')" title="Справа, текст обтекает" aria-label="Обтекание справа">{!! $ico('align-right') !!}</button>
                    <span class="sep"></span>
                    <button type="button" class="ed-btn" @mousedown.prevent @click="$refs.replaceFile.click()" :disabled="uploading" title="Заменить картинку" aria-label="Заменить картинку">{!! $ico('upload') !!}</button>
                    <button type="button" class="ed-btn is-bad" @mousedown.prevent @click="removeNode()" title="Удалить" aria-label="Удалить картинку">{!! $ico('trash') !!}</button>
                </div>
                <div x-show="['embed', 'gallery', 'compare'].includes(bar?.kind)" class="ed-row" @mousedown.prevent>
                    {{-- A578 · живая карточка: строка или карточка; сравнение — поменять состав --}}
                    <template x-if="bar?.kind === 'embed' && !bar?.yt"><span class="ed-row">
                        <button type="button" class="ed-btn ed-btn-text" :class="!bar?.view && 'is-on'" @click="embedViewSet('row')">Строка</button>
                        <button type="button" class="ed-btn ed-btn-text" :class="bar?.view === 'card' && 'is-on'" @click="embedViewSet('card')">Карточка</button>
                        <span class="sep"></span>
                    </span></template>
                    <button type="button" class="ed-btn ed-btn-text" x-show="bar?.kind === 'compare'" @click="editCompare()">{!! $ico('pen') !!}<span>Состав</span></button>
                    <button type="button" class="ed-btn ed-btn-text is-bad" @click="removeNode()">{!! $ico('trash') !!}<span x-text="bar?.kind === 'gallery' ? 'Удалить галерею' : 'Удалить вставку'"></span></button>
                </div>
            </div>
        </div>

        {{-- ===== Боковая панель ===== --}}
        {{-- A575 · Разделы сворачиваются (<details>): открыто только нужное каждый раз, остальное — одной строкой --}}
        <aside class="ed-side" x-show="!focus" x-transition.opacity>
            {{-- Публикация --}}
            <details class="ed-sec" open>
                <summary>Публикация</summary>
                <div class="ed-sec-body">
                <div class="grid {{ $isPage ? '' : 'grid-cols-2' }} gap-3">
                    <label class="field"><span>Статус</span>
                        <select name="status" class="input !py-2.5 !pl-3 !pr-7 text-sm">@foreach ($opts('status') as $k => $l)<option value="{{ $k }}" @selected($v('status') === $k)>{{ $l }}</option>@endforeach</select>
                    </label>
                    @unless ($isPage)
                    <label class="field"><span>Формат</span>
                        <select name="kind" class="input !py-2.5 !pl-3 !pr-7 text-sm">@foreach ($opts('kind') as $k => $l)<option value="{{ $k }}" @selected($v('kind') === $k)>{{ $l }}</option>@endforeach</select>
                    </label>
                    @endunless
                </div>
                <label class="field"><span>Дата и время</span>
                    <input type="datetime-local" name="published_at" value="{{ $v('published_at') }}" class="input !py-2.5">
                    <span class="text-xs faint !font-normal">Пусто — сейчас. Будущая — выйдет сама.</span>
                </label>
                {{-- A59 · ширина текста на витрине --}}
                <label class="field" title="Авто — широкая, если в тексте таблица на 4+ колонки. Читатель может переключить сам."><span>Ширина текста</span>
                    <select name="layout" class="input !py-2.5 text-sm">@foreach (\App\Models\Post::LAYOUTS as $k => $l)<option value="{{ $k }}" @selected((string) $v('layout') === (string) $k)>{{ $l }}</option>@endforeach</select>
                </label>
                <div class="grid gap-2">
                    @if ($isPage)
                        <label class="field"><span>Ссылка в меню сайта</span>
                            <select name="nav" class="input !py-2.5 text-sm">@foreach ($opts('nav') as $k => $l)<option value="{{ $k }}" @selected((string) $v('nav') === (string) $k)>{{ $l }}</option>@endforeach</select>
                        </label>
                        <label class="field"><span>Порядок в меню</span><input type="number" name="nav_sort" value="{{ $v('nav_sort') }}" min="0" max="65000" class="input !py-2.5 text-sm"></label>
                        <label class="switch"><span>Показывать в ленте журнала</span><input type="hidden" name="in_feed" value="0"><input type="checkbox" name="in_feed" value="1" class="sr-only" @checked($v('in_feed'))><i></i></label>
                    @else
                    <label class="switch" title="Попадает в Hero-слайдер главной и наверх ленты журнала"><span>На главную</span><input type="hidden" name="is_featured" value="0"><input type="checkbox" name="is_featured" value="1" class="sr-only" @checked($v('is_featured'))><i></i></label>
                    @endif
                    <label class="switch"><span>Комментарии открыты</span><input type="hidden" name="allow_comments" value="0"><input type="checkbox" name="allow_comments" value="1" class="sr-only" @checked($v('allow_comments'))><i></i></label>
                </div>
                @if ($state === 'published')
                    <button type="button" class="ed-link-btn" @click="submit('draft')">Снять с публикации</button>
                @endif
                </div>
            </details>

            {{-- Обложка --}}
            <details class="ed-sec" open>
                <summary>Обложка</summary>
                <div class="ed-sec-body">
                <input type="hidden" name="cover" :value="cover">
                <input type="hidden" name="cover_remove" x-ref="coverRemove" value="0">
                <input type="file" name="cover_file" accept="image/*" class="hidden" x-ref="coverFile" @change="coverPicked($event)">
                <div class="ed-cover" :class="coverDrag && 'is-drag'" @click="$refs.coverFile.click()" @dragover.prevent="coverDrag = true" @dragleave="coverDrag = false" @drop.prevent="coverDrag = false; coverPicked($event)" role="button" tabindex="0" aria-label="Выбрать обложку">
                    <template x-if="coverPreview"><img :src="coverPreview" alt=""></template>
                    <div x-show="!coverPreview" class="p-4 text-sm muted grid justify-items-center gap-2">@include('partials.icon', ['i' => 'image', 'c' => 'w-7 h-7']) <span><b class="text-[var(--text)]">Перетащите или нажмите</b><br>до 8 МБ</span></div>
                </div>
                <div class="flex gap-2" x-show="coverPreview" x-cloak>
                    <button type="button" class="btn btn-ghost !py-1.5 text-sm flex-1" @click="$refs.coverFile.click()">Заменить</button>
                    <button type="button" class="btn btn-ghost !py-1.5 text-sm text-[var(--bad)]" @click="removeCover()">Убрать</button>
                </div>
                <input name="cover_alt" value="{{ $v('cover_alt') }}" class="input !py-2 text-sm" placeholder="Что на картинке (alt)" maxlength="200">
                <input name="cover_caption" value="{{ $v('cover_caption') }}" class="input !py-2 text-sm" placeholder="Подпись / автор фото" maxlength="200">
                </div>
            </details>

            @unless ($isPage)
            {{-- Рубрика, страна, автор, теги --}}
            <details class="ed-sec" open>
                <summary>Рубрика и теги</summary>
                <div class="ed-sec-body">
                {{-- A136 · раздел журнала — первый уровень; пусто — раздел рубрики --}}
                <label class="field"><span>Раздел журнала</span>
                    <select name="section_id" class="input !py-2.5"><option value="">— как у рубрики —</option>@foreach ($opts('section_id') as $k => $l)<option value="{{ $k }}" @selected((string) $v('section_id') === (string) $k)>{{ $l }}</option>@endforeach</select>
                </label>
                <label class="field"><span>Рубрика</span>
                    <select name="category_id" class="input !py-2.5"><option value="">— без рубрики —</option>@foreach ($opts('category_id') as $k => $l)<option value="{{ $k }}" @selected((string) $v('category_id') === (string) $k)>{{ $l }}</option>@endforeach</select>
                </label>
                <div class="grid grid-cols-2 gap-3">
                    <label class="field"><span>Страна</span>
                        <select name="country_id" class="input !py-2.5"><option value="">Все страны</option>@foreach ($opts('country_id') as $k => $l)<option value="{{ $k }}" @selected((string) $v('country_id') === (string) $k)>{{ $l }}</option>@endforeach</select>
                    </label>
                    <label class="field"><span>Автор</span>
                        <select name="author_id" class="input !py-2.5"><option value="">—</option>@foreach ($opts('author_id') as $k => $l)<option value="{{ $k }}" @selected((string) $v('author_id') === (string) $k)>{{ $l }}</option>@endforeach</select>
                    </label>
                </div>
                <label class="field"><span>Теги</span>
                    <input name="tags" value="{{ $v('tags') }}" class="input !py-2.5" placeholder="вклады, ставки, Kaspi" maxlength="1000">
                    <span class="text-xs faint !font-normal">Через запятую, новые создаются сами</span>
                </label>
                </div>
            </details>

            {{-- Связи --}}
            <details class="ed-sec" open>
                <summary>О ком материал <span class="ed-sec-count" x-show="links.length" x-text="links.length"></span></summary>
                <div class="ed-sec-body">
                <p class="text-xs muted">Публикация появится на страницах отмеченного и того, что с ним связано: карта → банк, пакеты, платёжная система.</p>
                <template x-for="k in links" :key="k"><input type="hidden" name="links[]" :value="k"></template>
                <div class="relative" @click.outside="lookupItems = []">
                    <input x-model="lookupQ" @focus="lookupFor = 'links'" @input.debounce.250ms="lookupFor = 'links'; lookup()" class="input !py-2.5" placeholder="Найти банк, карту, вклад…" aria-label="Добавить связь">
                    <div class="ed-menu w-full max-h-72 overflow-y-auto" x-show="lookupFor === 'links' && lookupItems.length" x-cloak>
                        <template x-for="it in lookupItems" :key="it.key">
                            <button type="button" @click="addLink(it)" :disabled="links.includes(it.key)" :class="links.includes(it.key) && 'opacity-40'">
                                <span class="chip !py-0 !text-[0.68rem] shrink-0" x-text="it.label"></span><span class="min-w-0"><b class="block truncate" x-text="it.title"></b><span class="hint truncate" x-text="it.sub"></span></span>
                            </button>
                        </template>
                    </div>
                </div>
                <div class="flex flex-wrap gap-1.5" x-show="links.length">
                    <template x-for="k in links" :key="k">
                        <span class="ed-chip"><span class="faint text-[0.7rem]" x-text="linkItems[k]?.label || k.split(':')[0]"></span><span class="truncate" x-text="linkItems[k]?.title || k.split(':')[1]"></span><button type="button" @click="removeLink(k)" aria-label="Убрать">×</button></span>
                    </template>
                </div>
                <div x-show="derived().length" x-cloak>
                    <p class="text-xs muted mb-1.5">Добавится автоматически:</p>
                    <div class="flex flex-wrap gap-1.5"><template x-for="d in derived()" :key="d"><span class="ed-chip is-derived" x-text="d"></span></template></div>
                </div>
                </div>
            </details>

            @endunless

            {{-- SEO --}}
            <details class="ed-sec" @if ($v('seo_title') || $v('seo_description') || $errors->has('slug')) open @endif>
                <summary>Адрес и поисковики</summary>
                <div class="ed-sec-body">
                <div class="ed-seo">
                    <p class="u truncate">{{ preg_replace('#^https?://#', '', url($isPage ? '/' : '/blog')) }}{{ $isPage ? '' : '/' }}<span x-text="slug || slugify(title) || '…'"></span></p>
                    <p class="t line-clamp-1" x-text="(seoTitle || title || 'Заголовок') + ' · {{ settings('site.name') }}'"></p>
                    <p class="d line-clamp-2" x-text="seoDescription || lead || 'Описание возьмём из лида.'"></p>
                </div>
                <label class="field"><span>Адрес</span><input name="slug" x-model="slug" class="input !py-2.5 font-mono text-sm" :placeholder="slugify(title) || 'из заголовка'" maxlength="191"></label>
                <label class="field"><span class="flex justify-between">SEO-заголовок <span class="ed-count faint" :class="seoTitle.length > 60 && 'is-over'" x-text="seoTitle.length + '/60'"></span></span><input name="seo_title" x-model="seoTitle" class="input !py-2.5" maxlength="200" :placeholder="title"></label>
                <label class="field"><span class="flex justify-between">SEO-описание <span class="ed-count faint" :class="seoDescription.length > 160 && 'is-over'" x-text="seoDescription.length + '/160'"></span></span><textarea name="seo_description" x-model="seoDescription" rows="3" class="input" maxlength="300" :placeholder="lead"></textarea></label>
                </div>
            </details>

            {{-- Источник --}}
            @unless ($isPage)
            <details class="ed-sec" @if ($v('source_name') || $v('source_url')) open @endif>
                <summary>Источник</summary>
                <div class="ed-sec-body">
                <input name="source_name" value="{{ $v('source_name') }}" class="input !py-2.5" placeholder="Нацбанк РК, пресс-релиз банка…" maxlength="120">
                <input name="source_url" type="url" value="{{ $v('source_url') }}" class="input !py-2.5" placeholder="https://…" maxlength="255">
                </div>
            </details>
            @endunless

            @if ($model)
                <section class="ed-stats">
                    <div class="flex justify-between"><span class="muted">Просмотры</span><b class="tabular">{{ number_format($model->views, 0, ',', ' ') }}</b></div>
                    @unless ($isPage)<div class="flex justify-between"><span class="muted">Комментарии</span><a class="font-semibold underline underline-offset-4" href="{{ route('admin.resource.index', ['comments', 'q' => $model->title]) }}">{{ $model->comments()->count() }}</a></div>@endunless
                    @if (data_get($model->meta, 'wp.link'))<div class="flex justify-between gap-3"><span class="muted">Было на WordPress</span><a class="truncate underline underline-offset-4" href="{{ data_get($model->meta, 'wp.link') }}" target="_blank" rel="noopener">{{ rawurldecode(parse_url(data_get($model->meta, 'wp.link'), PHP_URL_PATH) ?? '') }}</a></div>@endif
                    <div class="flex justify-between"><span class="muted">Создано</span><span>{{ $model->created_at->translatedFormat('j M Y, H:i') }}</span></div>
                </section>
            @endif
        </aside>
    </div>
</form>

@if ($model)
    <form method="POST" action="{{ route('admin.resource.destroy', [$key, $model->id]) }}" onsubmit="return confirm(@js($noun[3]))">
        @csrf @method('DELETE')
        <button class="btn btn-outline !py-2 text-sm text-[var(--bad)]">@include('partials.icon', ['i' => 'trash', 'c' => 'w-4 h-4']) {{ $noun[4] }}</button>
    </form>
@endif
@endsection
