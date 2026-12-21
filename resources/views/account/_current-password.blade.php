{{-- A583 · «Текущий пароль» в формах почты, пароля и удаления.
     С привязанным TSOY ID вместо пароля сайта (его может и не быть: аккаунт создан входом через TSOY ID) — подтверждение там.
     $ssoId, $reauth, $confirmUrl, $ssoName — со страницы настроек; $to — куда вернуться после подтверждения. --}}
@if ($reauth)
    <p class="text-sm muted flex items-center gap-2">@include('partials.icon', ['i' => 'check', 'c' => 'w-4 h-4 status-approved']) Подтверждено через {{ $ssoName }}</p>
@else
    <div class="field">
        <div class="field-head"><span>Текущий пароль</span>
            @if ($ssoId)<a href="{{ $confirmUrl($to) }}" class="text-xs font-semibold underline underline-offset-2">Нет пароля? Через {{ $ssoName }}</a>@endif</div>
        <input name="current_password" type="password" class="input" required autocomplete="current-password" aria-label="Текущий пароль">
    </div>
@endif
