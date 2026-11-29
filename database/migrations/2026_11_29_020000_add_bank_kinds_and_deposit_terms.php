<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A200 · Тип финансовой организации и возможности банка; вид вклада, порядок выплаты процентов, досрочное изъятие.
 * Старое поле deposit_products.capitalization (monthly | end | none) раскладывается на interest_period + interest_to и удаляется.
 */
return new class extends Migration
{
    private const ALL_FEATURES = ['accounts', 'cards', 'salary', 'deposits', 'loans', 'mortgage', 'transfers', 'business'];

    public function up(): void
    {
        Schema::table('banks', function (Blueprint $table) {
            $table->string('kind', 16)->default('universal')->index()->after('name'); // App\Enums\BankKind
            $table->boolean('is_state')->default(false)->after('kind');                 // государственный институт / госучастие
            $table->json('features')->nullable()->after('is_state');                    // App\Enums\BankFeature: что можно сделать в банке
        });
        DB::table('banks')->update(['features' => json_encode(self::ALL_FEATURES)]);
        // Отбасы банк (KZ) — государственный оператор жилстройсбережений: вклады, жилищные займы и ипотека, без карт и зарплаты
        DB::table('banks')->where('code', 'OTBASY')->update(['kind' => 'housing', 'is_state' => true, 'features' => json_encode(['deposits', 'loans', 'mortgage'])]);
        $otbasy = DB::table('banks')->where('code', 'OTBASY')->pluck('id');

        Schema::table('deposit_products', function (Blueprint $table) {
            $table->string('kind', 16)->default('standard')->index()->after('type'); // App\Enums\DepositKind
            $table->string('state_support')->nullable()->after('kind');               // «премия государства до 7% в год»
            $table->boolean('insured')->default(true)->after('state_support');        // входит в систему гарантирования
            $table->string('interest_period', 16)->nullable()->after('term_max');     // daily | monthly | quarterly | yearly | end
            $table->string('interest_to', 16)->nullable()->after('interest_period');  // deposit (капитализация) | account | choice
            $table->string('early_withdrawal', 16)->nullable()->after('can_withdraw'); // keep_rate | reduced_rate | no_interest | penalty | forbidden
            $table->decimal('early_rate', 6, 3)->nullable()->after('early_withdrawal'); // ставка при досрочном расторжении
            $table->unsignedSmallInteger('penalty_days')->nullable()->after('early_rate'); // штраф, если раньше N дней
            $table->decimal('penalty_fee', 6, 3)->nullable()->after('penalty_days');   // комиссия, % от суммы
            $table->string('early_note')->nullable()->after('penalty_fee');            // подробности словами
        });

        foreach (['monthly' => ['monthly', 'deposit'], 'end' => ['end', 'deposit'], 'none' => [null, 'account']] as $old => [$period, $to]) {
            DB::table('deposit_products')->where('capitalization', $old)->update(['interest_period' => $period, 'interest_to' => $to]);
        }
        Schema::table('deposit_products', fn (Blueprint $table) => $table->dropColumn('capitalization'));
        // вклады Отбасы — жилстройсбережения с премией государства
        DB::table('deposit_products')->whereIn('bank_id', $otbasy)->update(['kind' => 'housing']);
    }

    public function down(): void
    {
        Schema::table('deposit_products', fn (Blueprint $table) => $table->string('capitalization', 16)->nullable());
        DB::table('deposit_products')->where('interest_to', 'account')->update(['capitalization' => 'none']);
        DB::table('deposit_products')->where('interest_to', '!=', 'account')->whereIn('interest_period', ['monthly', 'end'])->update(['capitalization' => DB::raw('interest_period')]);

        Schema::table('deposit_products', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'state_support', 'insured', 'interest_period', 'interest_to', 'early_withdrawal', 'early_rate', 'penalty_days', 'penalty_fee', 'early_note']);
        });
        Schema::table('banks', function (Blueprint $table) {
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'is_state', 'features']);
        });
    }
};
