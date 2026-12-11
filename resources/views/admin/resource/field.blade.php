{{-- A24 · Одно поле формы ресурса. Имя с точкой (regulator.short) → name="regulator[short]". --}}
@php
    $type = $f['type'] ?? 'text';
    $dot = $f['name'];
    $name = \App\Admin\Resource::inputName($dot);
    $id = 'f-'.str_replace('.', '-', $dot);
    $val = old($dot, $value);
    $required = in_array('required', $f['rules'] ?? [], true);
    $span = ($f['span'] ?? 1) === 2 || in_array($type, ['textarea', 'json', 'checks'], true) ? 'sm:col-span-2' : '';
@endphp
@if ($type === 'bool')
    <label class="switch {{ $span }} self-end py-2" for="{{ $id }}">
        <span>{{ $f['label'] }}</span>
        <input type="hidden" name="{{ $name }}" value="0">
        <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" class="sr-only" @checked((bool) $val)><i></i>
    </label>
@else
    <div class="field content-start {{ $span }}">
        <label for="{{ $id }}" class="text-[0.85rem] font-semibold">{{ $f['label'] }} @if ($required)<span class="text-[var(--bad)]" aria-hidden="true">*</span>@endif</label>
        @switch($type)
            @case('textarea')
                <textarea id="{{ $id }}" name="{{ $name }}" rows="4" class="input {{ $f['class'] ?? '' }}" placeholder="{{ $f['placeholder'] ?? '' }}">{{ $val }}</textarea>
                @break
            @case('json')
                <textarea id="{{ $id }}" name="{{ $name }}" rows="5" class="input font-mono text-sm" spellcheck="false" placeholder="{{ $f['placeholder'] ?? '{}' }}">{{ $val }}</textarea>
                @break
            @case('list')
                <textarea id="{{ $id }}" name="{{ $name }}" rows="3" class="input {{ $f['class'] ?? '' }}" placeholder="{{ $f['placeholder'] ?? '' }}">{{ $val }}</textarea>
                @break
            @case('checks')
                {{-- A32 · набор флажков: name[]; опции с «группа|подпись» группируются --}}
                @php
                    $groups = collect($resource->options($f['options']))->groupBy(fn ($l) => str_contains($l, '|') ? \Illuminate\Support\Str::before($l, '|') : '', true);
                    // A334 · длинный набор по группам (системы и уровни): видны первые две группы и те, где что-то отмечено; остальные — «Ещё»
                    $picked = array_map('strval', (array) $val);
                    $folded = $groups->count() > 3
                        ? $groups->keys()->slice(2)->reject(fn ($g) => $groups[$g]->keys()->map(fn ($k) => (string) $k)->intersect($picked)->isNotEmpty())->values()->all()
                        : [];
                @endphp
                <div class="grid gap-3" x-data="{ more: false }">
                    @foreach ($groups as $g => $opts)
                        <div class="flex flex-wrap gap-2 items-center" @if (in_array($g, $folded, true)) x-show="more" x-cloak @endif>
                            @if ($g !== '')<span class="text-xs font-semibold faint w-full sm:w-28 shrink-0">{{ $g }}</span>@endif
                            @foreach ($opts as $v => $l)
                                <label class="check-pill">
                                    <input type="checkbox" name="{{ $name }}[]" value="{{ $v }}" class="sr-only" @checked(in_array((string) $v, array_map('strval', (array) $val), true))>
                                    {{ \Illuminate\Support\Str::after($l, '|') }}
                                </label>
                            @endforeach
                        </div>
                    @endforeach
                    @if ($folded)
                        <button type="button" class="check-more" x-show="!more" @click="more = true">Ещё: {{ implode(', ', $folded) }}</button>
                    @endif
                </div>
                @break
            @case('select')
                <select id="{{ $id }}" name="{{ $name }}" class="input">
                    @unless ($required)<option value="">—</option>@endunless
                    @foreach ($resource->options($f['options']) as $v => $l)
                        @continue($v === '' && ! $required)
                        <option value="{{ $v }}" @selected((string) $val === (string) $v)>{{ $l }}</option>
                    @endforeach
                </select>
                @break
            @case('image')
                {{-- A54 · картинка: файл (SVG/PNG/WebP/JPG) или путь/URL; пусто — рисунок по умолчанию.
                     A242 · кнопка вместо системного поля выбора файла (оно растягивало колонку), «Убрать», имя выбранного файла. --}}
                <div class="img-field" x-data="{ src: @js($val), file: '', pick(e) { const f = e.target.files[0]; this.file = f ? f.name : ''; if (f) this.src = URL.createObjectURL(f) }, clear() { this.src = ''; this.file = ''; this.$refs.file.value = ''; this.$refs.path.value = '' } }">
                    <span class="img-field-preview {{ ! empty($f['round']) ? 'is-round' : '' }}">
                        <img x-show="src" :src="src" alt="" @if (! $val) x-cloak @endif>
                        <span x-show="!src" class="faint text-[10px] leading-tight text-center px-1" @if ($val) x-cloak @endif>{{ $f['empty'] ?? 'нет' }}</span>
                    </span>
                    <div class="grid gap-2 min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2 min-w-0">
                            <label class="btn btn-ghost !py-1.5 !px-3 text-xs cursor-pointer">
                                @include('partials.icon', ['i' => 'upload', 'c' => 'w-3.5 h-3.5']) Загрузить
                                <input type="file" x-ref="file" name="{{ $name }}__upload" accept=".svg,.png,.jpg,.jpeg,.webp,.gif,image/svg+xml,image/png,image/webp,image/jpeg,image/gif" class="sr-only" @change="pick($event)">
                            </label>
                            <button type="button" class="btn btn-ghost !py-1.5 !px-3 text-xs" x-show="src" @click="clear" @if (! $val) x-cloak @endif>@include('partials.icon', ['i' => 'x', 'c' => 'w-3.5 h-3.5']) Убрать</button>
                            <span class="faint text-xs truncate min-w-0" x-text="file"></span>
                        </div>
                        <input id="{{ $id }}" x-ref="path" name="{{ $name }}" value="{{ $val }}" class="input !py-2 text-sm font-mono w-full min-w-0" placeholder="/uploads/… или https://…" @input="src = $event.target.value; file = ''">
                    </div>
                </div>
                @error($dot.'__upload')<p class="error text-xs">{{ $message }}</p>@enderror
                @break
            @case('color')
                <div class="flex gap-2"><input type="color" class="input !p-1 h-12 w-16" value="{{ $val ?: '#7b5cff' }}" oninput="this.nextElementSibling.value = this.value" aria-label="{{ $f['label'] }}"><input id="{{ $id }}" name="{{ $name }}" class="input font-mono" value="{{ $val }}" placeholder="#7b5cff" oninput="if (/^#[0-9a-f]{6}$/i.test(this.value)) this.previousElementSibling.value = this.value"></div>
                @break
            @default
                <input id="{{ $id }}" name="{{ $name }}" value="{{ $val }}" class="input {{ $f['class'] ?? '' }}"
                       @if (! empty($f['slug_from'])) x-data="slugPreview(@js(array_map([\App\Admin\Resource::class, 'inputName'], (array) $f['slug_from'])), @js(\App\Admin\Resource::slugMap()))" :placeholder="preview" @endif {{-- A188 --}}
                       type="{{ ['number' => 'number', 'decimal' => 'number', 'date' => 'date', 'datetime' => 'datetime-local', 'email' => 'email', 'url' => 'url', 'password' => 'password'][$type] ?? 'text' }}"
                       @if ($type === 'decimal') step="any" inputmode="decimal" @endif @if ($type === 'number') step="1" inputmode="numeric" @endif
                       @if ($type === 'password') autocomplete="new-password" @endif placeholder="{{ $f['placeholder'] ?? '' }}"
                       @if (! empty($f['suggest'])) list="{{ $id }}-list" autocomplete="off" @endif>
                @if (! empty($f['suggest'])){{-- A189 · подсказки при вводе: значение → подпись --}}
                    <datalist id="{{ $id }}-list">@foreach ($resource->options($f['suggest']) as $sv => $sl)<option value="{{ $sv }}">{{ $sl }}</option>@endforeach</datalist>
                @endif
        @endswitch
        @if (! empty($f['help']))<p class="faint text-xs">{{ $f['help'] }}</p>@endif
        @foreach (collect($resource->lookups())->where('field', $dot) as $lk => $l){{-- A182 · подстановка по значению поля --}}
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1" x-data="lookupFill(@js(route('admin.resource.lookup', [$resource->key(), $lk])), @js($id), @js(isset($model) ? $model?->getKey() : null))">
                <button type="button" class="btn btn-ghost !py-1.5 !px-3 text-xs" @click="run" :disabled="busy" :aria-busy="busy">
                    @include('partials.icon', ['i' => 'spark', 'c' => 'w-3.5 h-3.5 text-[var(--brand-1)]']) <span>{{ $l['label'] }}</span>
                </button>
                <p x-show="msg" x-cloak x-text="msg" class="text-xs" :class="bad ? 'text-[var(--bad)]' : 'faint'" role="status"></p>
            </div>
        @endforeach
        @error($dot)<p class="error text-xs">{{ $message }}</p>@enderror
    </div>
@endif
