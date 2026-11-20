<?php

namespace App\Actions\Agreements;

use App\Models\ActivityLog;
use App\Models\Agreement;
use App\Models\User;
use App\Services\Agreements\Exceptions\AgreementActionException;
use Illuminate\Support\Facades\DB;

/**
 * The goods table of a draft agreement from Excel (agreement constructor). `handle()` stores the
 * rows parsed by GoodsTableReader (never the file) and replaces a table imported before;
 * `remove()` drops it. The agreement's value and currency follow the table (after removal: the
 * order again, if there is one), the variables snapshot and the non-standard flags are re-resolved
 * like in UpdateAgreementDraft, and the change is written to the activity log.
 */
class ImportAgreementLines
{
    public function __construct(protected GenerateAgreement $generate) {}

    /**
     * @param  array{currency: string, rows: list<array<string, mixed>>, net: int, vat: int, gross: int}  $table
     * @param  list<array{row: int, field: string, file: int, calculated: int}>  $warnings
     */
    public function handle(Agreement $agreement, User $user, array $table, string $fileName, array $warnings = []): Agreement
    {
        if ($table['rows'] === []) {
            throw new AgreementActionException('goods_no_rows');
        }

        return DB::transaction(function () use ($agreement, $user, $table, $fileName, $warnings): Agreement {
            $agreement = $this->editable($agreement);
            $agreement->lines = [
                ...$table,
                'source' => ['file' => mb_substr($fileName, 0, 255), 'imported_at' => now()->toIso8601String(), 'imported_by' => $user->id, 'warnings' => $warnings],
            ];
            $agreement->value_minor = (int) $table['gross'];
            $agreement->currency = $table['currency'];
            $agreement->save();
            $this->log($agreement, $user, 'lines_imported', ['file' => mb_substr($fileName, 0, 255), 'rows' => count($table['rows']), 'gross' => (int) $table['gross'], 'currency' => $table['currency']]);

            return $this->generate->refresh($agreement);
        });
    }

    public function remove(Agreement $agreement, User $user): Agreement
    {
        return DB::transaction(function () use ($agreement, $user): Agreement {
            $agreement = $this->editable($agreement);

            if ($agreement->lines === null) {
                return $agreement;
            }

            $agreement->lines = null;
            $agreement->value_minor = $agreement->order?->gross_minor;
            $agreement->currency = $agreement->order?->currency ?? $agreement->currency;
            $agreement->save();
            $this->log($agreement, $user, 'lines_removed', []);

            return $this->generate->refresh($agreement);
        });
    }

    protected function editable(Agreement $agreement): Agreement
    {
        $agreement = Agreement::query()->lockForUpdate()->findOrFail($agreement->id);

        if (! $agreement->status->isEditable()) {
            throw new AgreementActionException('not_editable');
        }

        return $agreement;
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    protected function log(Agreement $agreement, User $user, string $event, array $properties): void
    {
        ActivityLog::query()->create([
            'subject_type' => $agreement->getMorphClass(),
            'subject_id' => $agreement->id,
            'causer_id' => $user->id,
            'event' => $event,
            'properties' => [...$properties, 'version' => $agreement->version],
        ]);
    }
}
