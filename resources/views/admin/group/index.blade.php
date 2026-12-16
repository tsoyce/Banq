{{-- A503 · Группа TSOY: проекты в облаке группы для всех сайтов (tsoy.in, TSOY ID, TSOY.CLOUD, XSatsu, CV) --}}
@extends('layouts.admin', ['title' => 'Группа TSOY'])

@section('content')
<div class="flex flex-wrap items-end gap-3">
    <div>
        <p class="kicker">Сайт</p>
        <h1 class="font-display font-bold text-3xl">Группа TSOY</h1>
    </div>
    <a href="{{ route('group.config') }}" class="chip ml-auto mono" target="_blank" rel="noopener">config.json</a>
</div>

<form method="POST" action="{{ route('admin.group.update') }}" class="grid xl:grid-cols-[1fr_380px] gap-4 mt-6"
      x-data="{ list: @js(old('projects', $config['projects'])), max: {{ \App\Support\Group\GroupConfig::MAX }},
                move(i, d) { const j = i + d; if (j < 0 || j >= this.list.length) return; [this.list[i], this.list[j]] = [this.list[j], this.list[i]]; },
                add() { if (this.list.length < this.max) this.list.push({ id: '', mark: 'tsoy', name: '', url: 'https://', ru: '', en: '' }); } }">
    @csrf @method('PUT')
    <section class="card p-6 space-y-3">
        <h2 class="font-display font-bold text-lg">Проекты</h2>
        <template x-for="(p, i) in list" :key="i">
            <div class="grid sm:grid-cols-[auto_1fr_1fr_auto] gap-2 items-start rounded-2xl border border-[var(--line)] p-3">
                <div class="flex sm:flex-col gap-1">
                    <button type="button" class="btn btn-ghost !p-1.5" @click="move(i, -1)" :disabled="i === 0" aria-label="Выше" title="Выше">@include('partials.icon', ['i' => 'down', 'c' => 'w-4 h-4 rotate-180'])</button>
                    <button type="button" class="btn btn-ghost !p-1.5" @click="move(i, 1)" :disabled="i === list.length - 1" aria-label="Ниже" title="Ниже">@include('partials.icon', ['i' => 'down', 'c' => 'w-4 h-4'])</button>
                </div>
                <div class="grid gap-2">
                    <input class="input" :name="`projects[${i}][name]`" x-model="p.name" placeholder="Название" maxlength="40" required>
                    <input class="input mono" :name="`projects[${i}][url]`" x-model="p.url" placeholder="https://" required>
                    <div class="flex gap-2">
                        <select class="input" :name="`projects[${i}][mark]`" x-model="p.mark" aria-label="Знак">
                            @foreach ($marks as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                        </select>
                        <input class="input mono" :name="`projects[${i}][id]`" x-model="p.id" placeholder="метка" pattern="[a-z0-9\-]+" maxlength="40" required title="Латиница, цифры, дефис. Сайт отмечает себя этой меткой (here)">
                    </div>
                </div>
                <div class="grid gap-2">
                    <input class="input" :name="`projects[${i}][ru]`" x-model="p.ru" placeholder="Подпись" maxlength="60">
                    <input class="input" :name="`projects[${i}][en]`" x-model="p.en" placeholder="Caption (en)" maxlength="60">
                </div>
                <button type="button" class="btn btn-ghost !p-2" @click="list.splice(i, 1)" x-show="list.length > 1" aria-label="Убрать" title="Убрать">@include('partials.icon', ['i' => 'x', 'c' => 'w-4 h-4'])</button>
            </div>
        </template>
        <button type="button" class="btn btn-outline" @click="add()" x-show="list.length < max">@include('partials.icon', ['i' => 'plus', 'c' => 'w-4 h-4']) Проект</button>
        @foreach ($errors->getMessages() as $field => $msgs)
            @if (str_starts_with($field, 'projects'))<p class="error text-sm">{{ $msgs[0] }}</p>@endif
        @endforeach
    </section>

    <aside class="space-y-4">
        <section class="card p-6 grid gap-3">
            <h2 class="font-display font-bold text-lg">Ссылки и подписи</h2>
            <label class="field"><span>Об авторе</span><input name="author_url" class="input mono" value="{{ old('author_url', $config['author_url']) }}" required></label>
            <label class="field"><span>TSOY ID</span><input name="id_url" class="input mono" value="{{ old('id_url', $config['id_url']) }}" required></label>
            @foreach (['ru' => 'RU', 'en' => 'EN'] as $ln => $lnLabel)
                <p class="cell-label pt-2">{{ $lnLabel }}</p>
                <label class="field"><span>Заголовок</span><input name="texts[{{ $ln }}][group]" class="input" value="{{ old("texts.$ln.group", $config['texts'][$ln]['group']) }}" maxlength="80" required></label>
                <label class="field"><span>Строка внизу</span><input name="texts[{{ $ln }}][id]" class="input" value="{{ old("texts.$ln.id", $config['texts'][$ln]['id']) }}" maxlength="80" required></label>
                <label class="field"><span>Ссылка на автора</span><input name="texts[{{ $ln }}][author]" class="input" value="{{ old("texts.$ln.author", $config['texts'][$ln]['author']) }}" maxlength="80" required></label>
            @endforeach
            @foreach (['author_url', 'id_url'] as $f)@error($f)<p class="error text-sm">{{ $message }}</p>@enderror @endforeach
            <button class="btn btn-primary">Сохранить</button>
            <p class="text-sm muted">Сайты группы подхватят правку в течение минуты.</p>
        </section>
    </aside>
</form>
@endsection
