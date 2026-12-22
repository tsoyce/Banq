<?php

namespace App\Services\Exchange;

use App\Models\Country;
use Illuminate\Database\Eloquent\Model;

/** A22 · Состояние прогона: параметры, отчёт, страна по умолчанию, id импорта (для deposit_rates.import_id). */
final class ImportContext
{
    private ?Country $defaultCountry = null;

    private bool $countryResolved = false;

    public ?int $importId = null;

    /** A39 · id записи из служебного поля _id текущей строки (табличный редактор, API): поиск по id вместо естественного ключа — так можно переименовать код/slug. */
    public ?int $rowId = null;

    /** A331 · id записи, которую изменила последняя строка, — для журнала правок (App\Support\Tariffs\ChangeLog). */
    public ?int $recordId = null;

    public function __construct(public readonly ImportOptions $options, public readonly ImportReport $report = new ImportReport) {}

    /** Страна для строки: поле country → --country → настройка country.default → первая страна. */
    public function country(?string $value): Country
    {
        if ($value !== null && $value !== '') {
            return Country::findByIdentifier($value) ?? throw new RowError("страна «{$value}» не найдена — добавь её в countries");
        }
        if (! $this->countryResolved) {
            $this->defaultCountry = Country::findByIdentifier($this->options->country)
                ?? Country::findByIdentifier((string) settings('country.default', ''))
                ?? Country::query()->orderBy('sort')->first();
            $this->countryResolved = true;
        }

        return $this->defaultCountry ?? throw new RowError('нет ни одной страны — сначала импортируй countries');
    }

    /**
     * A590 · Сотрудник с ограничением по странам не создаёт, не меняет и не удаляет записи чужой страны через таблицу,
     * файл или сбор данных. Правило то же, что у карточек (AdminScope::permits). Вызывать до записи — и на прежних
     * значениях (чужую не увести к себе), и на новых (свою не отдать в чужую страну).
     */
    public function guard(?Model $m, Entity $entity): void
    {
        $path = $entity->countryPath();
        if ($m === null || $path === null || $this->options->countryIds === null) {
            return;
        }
        // связи могли загрузиться до смены bank_id — читаем заново
        $id = data_get((clone $m)->unsetRelations(), $path);
        if ($id === null ? ! $entity->countryNullable() : ! in_array((int) $id, $this->options->countryIds, true)) {
            throw new RowError('запись другой страны — у тебя нет к ней доступа');
        }
    }
}
