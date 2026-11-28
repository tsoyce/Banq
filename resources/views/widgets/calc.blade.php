{{-- A62 · Калькулятор дохода по вкладу. --}}
<section id="calc" class="card w-card space-y-5 scroll-mt-32" x-data="calc({{ $d['rate'] ?? 15 }})" data-reveal>
    <div>
        <h2 class="w-title">{{ $w['title'] ?: 'Калькулятор дохода' }}</h2>
        <p class="text-sm muted mt-1">Сколько принесёт вклад за срок</p>
    </div>
    <label class="field"><span>Сумма</span>
        <input type="text" inputmode="numeric" class="input tabular font-semibold" :value="money(amount)" @input="amount = +($event.target.value.replace(/\D/g, '')) || 0"></label>
    <div class="grid grid-cols-2 gap-3">
        <label class="field"><span>Срок, мес.</span><input type="number" min="1" max="60" x-model.number="months" class="input tabular"></label>
        <label class="field"><span>Ставка, %</span><input type="number" step="0.01" x-model.number="rate" class="input tabular"></label>
    </div>
    <input type="range" min="1" max="36" x-model.number="months" class="range" aria-label="Срок">
    <label class="flex items-center justify-between text-sm font-medium">Капитализация ежемесячно
        <input type="checkbox" x-model="cap" class="w-4 h-4 accent-[var(--ink)]"></label>
    <div class="plate p-4 space-y-2 text-sm">
        <div class="flex justify-between"><span class="muted">Доход</span><b class="tabular text-lg" x-text="'+' + money(income)"></b></div>
        <div class="flex justify-between border-t border-[var(--line)] pt-2"><span class="muted">Через <span x-text="months"></span> мес.</span><b class="tabular" x-text="money(amount + income)"></b></div>
    </div>
    <a :href="'{{ route('deposits.index') }}?amount=' + Math.round(amount) + '&sort=income'" class="btn btn-primary w-full">Найти вклад с этой ставкой</a>
</section>
