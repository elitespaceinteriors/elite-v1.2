<?php

namespace App\Services;

use App\Models\QuotationFamily;
use App\Models\QuotationNumberSeries;
use App\Models\QuotationSequence;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class QuotationNumberingService
{
    /** Reserve a unique quotation number for a new working draft or committed quotation. */
    public function allocate(string $seriesName = 'standard'): array
    {
        $today = now();
        $startYear = $today->month >= 4 ? $today->year : $today->year - 1;
        $financialYear = substr((string) $startYear, -2).'-'.substr((string) ($startYear + 1), -2);

        $series = QuotationNumberSeries::query()->where('series_name', $seriesName)->where('is_active', true)->lockForUpdate()->first();
        if ($series === null) throw ValidationException::withMessages(['quotation_number' => 'Activate a quotation number series before committing a quotation.']);

        $sequence = QuotationSequence::query()->where('quotation_number_series_id', $series->id)->where('financial_year', $financialYear)->lockForUpdate()->first();
        if ($sequence === null) {
            $sequence = QuotationSequence::query()->create([
                'quotation_number_series_id' => $series->id,
                'financial_year' => $financialYear,
                'next_value' => $series->start_sequence,
            ]);
        }

        $numberValue = (int) $sequence->next_value;
        do {
            $number = sprintf('%s-%s-%03d', $series->display_prefix, $financialYear, $numberValue);
            $numberValue++;
        } while (QuotationFamily::query()->where('quotation_number', $number)->exists());

        $sequence->next_value = $numberValue;
        $sequence->save();
        if ($series->first_allocated_at === null) {
            $series->first_allocated_at = now();
            $series->save();
        }

        return ['quotation_number' => $number, 'series_id' => $series->id, 'financial_year' => $financialYear];
    }

    public function display(QuotationFamily $family, int $revision): string
    {
        return $family->quotation_number.'-R'.$revision;
    }

    /** Create an independent named prefix series. */
    public function createSeries(User $actor, string $name, string $prefix, int $startSequence): QuotationNumberSeries
    {
        $this->assertAdministrator($actor);
        $data = $this->validateSeries($name, $prefix, $startSequence, true);
        $series = DB::transaction(fn (): QuotationNumberSeries => QuotationNumberSeries::query()->create($data + ['is_active' => true]));
        $this->audit('quotation_number_series.created', $series, [], ['series_name' => $series->series_name, 'display_prefix' => $series->display_prefix, 'start_sequence' => $series->start_sequence]);
        return $series;
    }

    public function updateSeries(User $actor, QuotationNumberSeries $series, string $prefix, int $startSequence, bool $active): QuotationNumberSeries
    {
        $this->assertAdministrator($actor);
        $data = $this->validateSeries($series->series_name, $prefix, $startSequence, false, $series);

        return DB::transaction(function () use ($actor, $series, $data, $active): QuotationNumberSeries {
            $locked = QuotationNumberSeries::query()->lockForUpdate()->findOrFail($series->id);
            $before = ['display_prefix' => $locked->display_prefix, 'start_sequence' => $locked->start_sequence, 'is_active' => $locked->is_active];
            $hasAllocations = $locked->first_allocated_at !== null || $locked->sequences()->exists();
            if ($hasAllocations && ($locked->display_prefix !== $data['display_prefix'] || (int) $locked->start_sequence !== $data['start_sequence'])) {
                throw ValidationException::withMessages(['series' => 'Prefix and starting sequence are locked after a number has been allocated. Create a separate series for future quotations.']);
            }
            if ($locked->is_active && ! $active && ! QuotationNumberSeries::query()->where('is_active', true)->where('id', '!=', $locked->id)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'At least one quotation number series must remain active.']);
            }
            $locked->fill($data + ['is_active' => $active])->save();
            $this->audit('quotation_number_series.updated', $locked, $before, ['display_prefix' => $locked->display_prefix, 'start_sequence' => $locked->start_sequence, 'is_active' => $locked->is_active]);
            return $locked->refresh();
        });
    }

    /** @return list<QuotationNumberSeries> */
    public function seriesForAdministrator(User $actor): array
    {
        $this->assertAdministrator($actor);
        return QuotationNumberSeries::query()->withCount('sequences')->orderBy('series_name')->get()->all();
    }

    private function assertAdministrator(User $actor): void
    {
        if (! $actor->hasPermission('administration.system.manage')) throw new AuthorizationException('You may not manage quotation number series.');
    }

    private function validateSeries(string $name, string $prefix, int $startSequence, bool $creating = false, ?QuotationNumberSeries $existing = null): array
    {
        $prefixUnique = Rule::unique('quotation_number_series', 'display_prefix');
        if ($existing !== null) $prefixUnique->ignore($existing->id);
        $validated = validator(['series_name' => $name, 'display_prefix' => $prefix, 'start_sequence' => $startSequence], [
            'series_name' => array_filter(['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9-]*$/', $creating ? Rule::unique('quotation_number_series', 'series_name') : null]),
            'display_prefix' => ['required', 'string', 'max:32', 'regex:/^[A-Z0-9]+(?:-[A-Z0-9]+)*$/', $prefixUnique],
            'start_sequence' => ['required', 'integer', 'min:1', 'max:99999999'],
        ])->validate();
        return $validated;
    }

    /** @param array<string, mixed> $before @param array<string, mixed> $after */
    private function audit(string $action, QuotationNumberSeries $series, array $before, array $after): void
    {
        if (class_exists(\App\Services\AuditLogger::class)) app(\App\Services\AuditLogger::class)->record($action, $series, $before, $after);
    }
}
