{{-- A213 · Кабинет — личные данные: ФИО, дата рождения, пол, телефон, сайт; у каждого поля — кто его видит.
     Имена полей — claims OIDC; поле от провайдера входа (TSOY ID) только для чтения. --}}
@use('App\Support\Profile\OidcClaims')
@use('App\Support\Profile\ProfileFields')
@php
    $err = $errors->personal;
    $vis = fn (string $key) => old('privacy.'.$key, ProfileFields::visibility($user, $key));
    $locked = fn (string $col) => ($p = $user->fromProvider($col)) ? (OidcClaims::PROVIDERS[$p]['label'] ?? $p) : null;
    $phoneCode = \App\Support\Countries::phoneCode($user->country_code) ?? '+7';
@endphp
<form id="personal" method="POST" action="{{ route('account.settings.personal') }}" class="card col-span-6 p-6 lg:p-8 space-y-6 scroll-mt-28" data-reveal
      x-data="{ lv: @js(collect(ProfileFields::PRIVACY)->map(fn ($_, $k) => $vis($k))) }">
    @csrf @method('PUT')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div><p class="kicker">03 / Личные данные</p><h2 class="font-display font-bold text-xl mt-1">О вас — и кто это видит</h2>
            <p class="text-sm muted mt-1 max-w-2xl">Всё необязательно. Рядом с каждым полем — кому показывать его в публичном профиле. Почту не видит никто.</p></div>
        <span class="chip">@include('partials.icon', ['i' => 'lock', 'c' => 'w-3.5 h-3.5']) по умолчанию — только вам</span>
    </div>

    @php
        $select = function (string $key) use ($vis) {
            $opts = collect(ProfileFields::levels($key))->map(fn ($label, $v) => '<option value="'.e($v).'"'.($vis($key) === $v ? ' selected' : '').'>'.e($label).'</option>')->implode('');
            $public = $key === 'birthdate' ? "lv.{$key} !== 'private' ? 'public' : 'private'" : "lv.{$key}";

            return new \Illuminate\Support\HtmlString('<select name="privacy['.$key.']" class="vis" aria-label="Кто видит: '.e(ProfileFields::PRIVACY[$key][0]).'" x-model="lv.'.$key.'" :data-level="'.$public.'">'.$opts.'</select>');
        };
        $lock = fn (?string $by) => $by ? new \Illuminate\Support\HtmlString('<span class="sso-lock" title="Меняется в '.e($by).'">'.view('partials.icon', ['i' => 'shield', 'c' => 'w-3 h-3'])->render().e($by).'</span>') : '';
    @endphp

    <div class="grid sm:grid-cols-3 gap-4">
        <div class="field"><label for="given_name" class="field-head">Имя {!! $lock($locked('given_name')) !!}</label>
            <input id="given_name" name="given_name" class="input" value="{{ old('given_name', $user->given_name) }}" maxlength="60" autocomplete="given-name" placeholder="Анна" @readonly($locked('given_name'))></div>
        <div class="field"><label for="family_name" class="field-head"><span class="inline-flex items-center gap-2">Фамилия {!! $lock($locked('family_name')) !!}</span> {!! $select('full_name') !!}</label>
            <input id="family_name" name="family_name" class="input" value="{{ old('family_name', $user->family_name) }}" maxlength="60" autocomplete="family-name" placeholder="Ким" @readonly($locked('family_name'))></div>
        <div class="field"><label for="middle_name" class="field-head"><span>Отчество <small class="muted font-normal">видно вместе с фамилией</small></span> {!! $lock($locked('middle_name')) !!}</label>
            <input id="middle_name" name="middle_name" class="input" value="{{ old('middle_name', $user->middle_name) }}" maxlength="60" autocomplete="additional-name" placeholder="Сергеевна" @readonly($locked('middle_name'))></div>

        <div class="field"><label for="birthdate" class="field-head"><span class="inline-flex items-center gap-2">Дата рождения {!! $lock($locked('birthdate')) !!}</span> {!! $select('birthdate') !!}</label>
            <input id="birthdate" name="birthdate" type="date" class="input" value="{{ old('birthdate', $user->birthdate?->format('Y-m-d')) }}" min="1900-01-01" max="{{ now()->subDay()->format('Y-m-d') }}" autocomplete="bday" @readonly($locked('birthdate'))></div>
        <div class="field"><label for="gender" class="field-head"><span class="inline-flex items-center gap-2">Пол {!! $lock($locked('gender')) !!}</span> {!! $select('gender') !!}</label>
            @if ($locked('gender'))
                <input id="gender" class="input" value="{{ ProfileFields::genderLabel($user->gender) }}" readonly>
            @else
                <select id="gender" name="gender" class="input">
                    <option value="">Не указан</option>
                    @foreach (ProfileFields::GENDERS as $v => $label)<option value="{{ $v }}" @selected(old('gender', $user->gender) === $v)>{{ $label }}</option>@endforeach
                </select>
            @endif</div>
        <div class="field"><label for="phone_number" class="field-head"><span class="inline-flex items-center gap-2">Телефон {!! $lock($locked('phone_number')) !!}</span> {!! $select('phone') !!}</label>
            <input id="phone_number" name="phone_number" type="tel" class="input tabular" value="{{ old('phone_raw', $user->phone_number ? ProfileFields::formatPhone($user->phone_number) : '') }}" maxlength="32" autocomplete="tel" inputmode="tel" placeholder="{{ $phoneCode }} …" @readonly($locked('phone_number'))>
            @if ($user->phone_number)<small class="text-xs muted">{{ $user->phone_verified_at ? 'Номер подтверждён' : 'Номер не подтверждён' }}</small>@endif</div>

        <div class="field sm:col-span-2"><label for="website" class="field-head"><span class="inline-flex items-center gap-2">Сайт или блог {!! $lock($locked('website')) !!}</span> {!! $select('website') !!}</label>
            <input id="website" name="website" type="url" class="input" value="{{ old('website', $user->website) }}" maxlength="191" autocomplete="url" placeholder="https://" @readonly($locked('website'))></div>
    </div>

    <div class="plate !px-4 !py-3 flex items-start gap-3 text-sm">
        <span class="icon-tile !w-9 !h-9 shrink-0">@include('partials.icon', ['i' => 'key', 'c' => 'w-4 h-4'])</span>
        <p class="muted"><b class="text-[var(--text)]">Скоро — вход через TSOY ID.</b> Подключите единый аккаунт TSOY — имя, дата рождения и телефон подтянутся оттуда сами,
            а здесь останется выбрать, кому их показывать.</p>
    </div>

    @if ($err->any())<ul class="error space-y-1">@foreach ($err->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
    <div class="flex flex-wrap items-center gap-3">
        <button class="btn btn-primary">Сохранить личные данные</button>
        <a href="{{ route('profile.show', $user->username) }}" class="btn btn-ghost">Посмотреть карточку</a>
    </div>
</form>
