{{-- A104 · Справа от источника данных: собрать сейчас, последние сборы. --}}
@php($runs = $source->harvests()->latest()->limit(8)->get())
<section class="card p-5 space-y-3">
    <h2 class="font-display font-bold text-lg">Сбор</h2>
    @error('harvest')<p class="error text-sm">{{ $message }}</p>@enderror
    <p class="muted text-sm">Собранное не пишется в каталог само — попадает в «Сбор данных», где видно «было → стало».</p>
    @if ($source->last_error)<p class="error text-xs">{{ $source->last_error }}</p>@endif
    <form method="POST" action="{{ route('admin.harvest.run', $source) }}">@csrf<button class="btn btn-primary !py-2 text-sm">@include('partials.icon', ['i' => 'refill', 'c' => 'w-4 h-4']) Собрать сейчас</button></form>
</section>
@if ($runs->isNotEmpty())
    <section class="card p-5">
        <h2 class="font-display font-bold text-lg mb-2">Сборы</h2>
        <ol class="divide-y divide-[var(--line)] text-sm">
            @foreach ($runs as $h)
                <li class="py-2"><a href="{{ route('admin.harvest.show', $h) }}" class="font-semibold hover:underline">{{ $h->title }}</a>
                    <span class="block faint text-xs">{{ \App\Models\Harvest::STATUSES[$h->status] }} · изменений {{ $h->changes() }}</span></li>
            @endforeach
        </ol>
    </section>
@endif
