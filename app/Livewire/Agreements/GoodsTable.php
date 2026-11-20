<?php

namespace App\Livewire\Agreements;

use App\Actions\Agreements\ImportAgreementLines;
use App\Models\Agreement;
use App\Models\User;
use App\Services\Agreements\Exceptions\AgreementActionException;
use App\Services\Agreements\GoodsTableReader;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The goods table of a draft agreement from an Excel file (agreement constructor): choose an
 * .xlsx file, check the first rows and the column mapping guessed from the header row, see the
 * totals and the warnings, then import. Importing again replaces the table; it can also be
 * removed. The file itself is never stored: it stays a temporary upload until the rows are saved.
 */
class GoodsTable extends Component
{
    use WithFileUploads;

    protected const PREVIEW_ROWS = 5;

    #[Locked]
    public int $agreementId;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    /** @var array<string, string> field => column index ('' = not in the file) */
    public array $mapping = [];

    public string $error = '';

    public function mount(int $agreementId): void
    {
        $this->agreementId = $agreementId;
        $this->authorize('view', $this->agreement);
    }

    #[Computed]
    public function agreement(): Agreement
    {
        return Agreement::query()->with(['customer', 'order'])->findOrFail($this->agreementId);
    }

    protected function currency(): string
    {
        return $this->agreement->currency ?? (string) config('crm.base_currency');
    }

    /**
     * The uploaded sheet, or the reason it could not be read.
     *
     * @return array{sheet: array{headers: list<string>, rows: list<array{row_no: int, cells: list<string>}>, guesses: array<string, int|null>}|null, error: string|null}
     */
    #[Computed]
    public function upload(): array
    {
        if (! $this->file instanceof TemporaryUploadedFile) {
            return ['sheet' => null, 'error' => null];
        }

        try {
            return ['sheet' => app(GoodsTableReader::class)->sheet($this->file->getRealPath(), $this->file->getClientOriginalName()), 'error' => null];
        } catch (AgreementActionException $exception) {
            return ['sheet' => null, 'error' => $exception->getMessage()];
        }
    }

    /**
     * The rows as they would be imported with the current mapping, or the reason they cannot be.
     *
     * @return array{result: array{table: array<string, mixed>, warnings: list<array{row: int, field: string, file: int, calculated: int}>, skipped: int}|null, error: string|null}
     */
    #[Computed]
    public function parsed(): array
    {
        $sheet = $this->upload['sheet'];

        if ($sheet === null) {
            return ['result' => null, 'error' => null];
        }

        try {
            return ['result' => app(GoodsTableReader::class)->parse($sheet, $this->mapping, $this->currency()), 'error' => null];
        } catch (AgreementActionException $exception) {
            return ['result' => null, 'error' => $exception->getMessage()];
        }
    }

    public function updatedFile(): void
    {
        $this->authorize('update', $this->agreement);
        $this->error = '';
        $this->mapping = [];
        unset($this->upload, $this->parsed);

        try {
            $this->validate(
                ['file' => ['required', 'file', 'extensions:xlsx', 'max:'.(int) config('agreements.goods_import.max_kb')]],
                ['file.extensions' => __('agreements.errors.goods_file_format'), 'file.max' => __('agreements.errors.goods_file_too_large', ['max' => round((int) config('agreements.goods_import.max_kb') / 1024, 1)])],
                ['file' => __('agreements.goods.file')],
            );
        } catch (ValidationException $exception) {
            $this->file = null;

            throw $exception;
        }

        foreach ($this->upload['sheet']['guesses'] ?? [] as $field => $column) {
            $this->mapping[$field] = $column === null ? '' : (string) $column;
        }
    }

    public function updatedMapping(): void
    {
        unset($this->parsed);
    }

    /** Drops the chosen file (the temporary upload is deleted, nothing of it is kept). */
    public function cancel(): void
    {
        if ($this->file instanceof TemporaryUploadedFile) {
            $this->file->delete();
        }

        $this->reset(['file', 'mapping', 'error']);
        $this->resetValidation();
        unset($this->upload, $this->parsed);
    }

    public function import(ImportAgreementLines $import): void
    {
        $this->authorize('update', $this->agreement);
        $this->error = '';
        $parsed = $this->parsed;

        if ($parsed['result'] === null) {
            $this->error = $parsed['error'] ?? $this->upload['error'] ?? __('agreements.errors.goods_file_required');

            return;
        }

        /** @var User $user */
        $user = auth()->user();

        try {
            $import->handle($this->agreement, $user, $parsed['result']['table'], $this->file->getClientOriginalName(), $parsed['result']['warnings']);
        } catch (AgreementActionException $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        $this->cancel();
        unset($this->agreement);
        $this->dispatch('agreement-updated');
    }

    public function removeTable(ImportAgreementLines $import): void
    {
        $this->authorize('update', $this->agreement);
        $this->error = '';

        try {
            $import->remove($this->agreement, auth()->user());
        } catch (AgreementActionException $exception) {
            $this->error = $exception->getMessage();

            return;
        }

        unset($this->agreement);
        $this->dispatch('agreement-updated');
    }

    public function render(): View
    {
        return view('livewire.agreements.goods-table', [
            'fields' => GoodsTableReader::FIELDS,
            'required' => GoodsTableReader::REQUIRED,
            'previewRows' => self::PREVIEW_ROWS,
            'currency' => $this->currency(),
        ]);
    }
}
