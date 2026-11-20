<section class="card p-5" aria-labelledby="goods-title" data-goods-table>
    @php
        $agreement = $this->agreement;
        $lines = $agreement->lines;
        $money = fn (int $minor, string $code): string => \App\Support\Money::of($minor, $code)->format();
        $upload = $this->upload;
        $parsed = $this->parsed;
    @endphp
    <h3 id="goods-title" class="font-semibold text-ink">{{ __('agreements.goods.title') }}</h3>
    <p class="mt-1 text-xs text-muted">{{ __('agreements.goods.help') }}</p>

    @if ($error !== '')
        <p class="mt-3 rounded-md border border-brand-600 bg-brand-50 px-3 py-2 text-sm text-brand-800" role="alert" data-goods-error>{{ $error }}</p>
    @endif

    @if ($lines !== null)
        <div class="mt-4 rounded-md border border-line p-3" data-goods-current>
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-5">
                <div class="min-w-0 lg:col-span-2"><dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('agreements.goods.file') }}</dt><dd class="mt-1 break-words text-ink">{{ $lines['source']['file'] ?? '—' }} · {{ trans_choice('agreements.goods.rows_count', count($lines['rows']), ['count' => count($lines['rows'])]) }}</dd></div>
                <div><dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('agreements.goods.columns.net') }}</dt><dd class="mt-1 whitespace-nowrap text-ink tabular-nums">{{ $money((int) $lines['net'], $lines['currency']) }}</dd></div>
                <div><dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('agreements.goods.columns.vat') }}</dt><dd class="mt-1 whitespace-nowrap text-ink tabular-nums">{{ $money((int) $lines['vat'], $lines['currency']) }}</dd></div>
                <div><dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('agreements.goods.columns.gross') }}</dt><dd class="mt-1 font-semibold whitespace-nowrap text-ink tabular-nums">{{ $money((int) $lines['gross'], $lines['currency']) }}</dd></div>
            </dl>
            @if (! empty($lines['source']['warnings']))
                <ul class="mt-3 space-y-1 rounded-md border border-brand-600 bg-brand-50 px-3 py-2 text-xs text-brand-800" data-goods-warnings>
                    @foreach ($lines['source']['warnings'] as $warning)
                        <li wire:key="saved-warning-{{ $loop->index }}"><x-icon name="warning" class="inline size-3.5" /> {{ __('agreements.goods.warning', ['row' => $warning['row'], 'column' => __('agreements.goods.columns.'.$warning['field']), 'file' => $money((int) $warning['file'], $lines['currency']), 'calculated' => $money((int) $warning['calculated'], $lines['currency'])]) }}</li>
                    @endforeach
                </ul>
            @endif
            @can('update', $agreement)
                <div class="mt-3 flex justify-end">
                    <button type="button" wire:click="removeTable" wire:confirm="{{ __('agreements.goods.remove_confirm') }}" class="btn btn-danger-outline btn-sm" data-action="remove-goods">{{ __('agreements.goods.remove') }}</button>
                </div>
            @endcan
        </div>
    @endif

    @can('update', $agreement)
        <div class="mt-4">
            <label for="goods-file" class="form-label">{{ $lines !== null ? __('agreements.goods.replace_file') : __('agreements.goods.choose_file') }}</label>
            <input wire:model="file" id="goods-file" type="file" accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" class="form-input">
            <p class="mt-1 text-xs text-muted">{{ __('agreements.goods.file_help', ['max' => round((int) config('agreements.goods_import.max_kb') / 1024, 1), 'rows' => (int) config('agreements.goods_import.max_rows')]) }}</p>
            <p class="mt-1 text-xs text-muted" wire:loading wire:target="file" role="status">{{ __('agreements.goods.reading') }}</p>
            @error('file') <p class="form-error">{{ $message }}</p> @enderror
            @if ($upload['error']) <p class="form-error" role="alert" data-goods-file-error>{{ $upload['error'] }}</p> @endif
        </div>

        @if ($upload['sheet'] !== null)
            @php($sheet = $upload['sheet'])
            <div class="mt-4 space-y-4" data-goods-mapping>
                <fieldset>
                    <legend class="form-label">{{ __('agreements.goods.mapping') }}</legend>
                    <p class="mb-2 text-xs text-muted">{{ __('agreements.goods.mapping_help') }}</p>
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        @foreach ($fields as $field)
                            <div wire:key="map-{{ $field }}">
                                <label for="map-{{ $field }}" class="form-label">{{ __('agreements.goods.columns.'.$field) }} @unless (in_array($field, $required, true)) <span class="text-xs font-normal text-muted">({{ __('common.optional') }})</span> @endunless</label>
                                <select wire:model.live="mapping.{{ $field }}" id="map-{{ $field }}" class="form-input">
                                    <option value="">{{ in_array($field, $required, true) ? '—' : __('agreements.goods.not_in_file') }}</option>
                                    @foreach ($sheet['headers'] as $column => $header)
                                        <option value="{{ $column }}">{{ $header !== '' ? $header : __('agreements.goods.column_no', ['number' => $column + 1]) }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                </fieldset>

                <div class="overflow-x-auto rounded-md border border-line">
                    <table class="min-w-full divide-y divide-line text-xs">
                        <caption class="sr-only">{{ __('agreements.goods.preview') }}</caption>
                        <thead class="bg-sidebar text-left font-semibold text-sidebar-text">
                            <tr>
                                @foreach ($sheet['headers'] as $column => $header)
                                    <th scope="col" class="px-2 py-1.5" wire:key="ph-{{ $column }}">{{ $header !== '' ? $header : __('agreements.goods.column_no', ['number' => $column + 1]) }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line bg-surface">
                            @foreach (array_slice($sheet['rows'], 0, $previewRows) as $row)
                                <tr wire:key="pr-{{ $row['row_no'] }}">
                                    @foreach ($row['cells'] as $cell)
                                        <td class="max-w-xs truncate px-2 py-1.5 text-ink">{{ $cell }}</td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-xs text-muted">{{ __('agreements.goods.preview_help', ['shown' => min($previewRows, count($sheet['rows'])), 'total' => count($sheet['rows'])]) }}</p>

                @if ($parsed['error'])
                    <p class="rounded-md border border-brand-600 bg-brand-50 px-3 py-2 text-sm text-brand-800" role="alert" data-goods-parse-error>{{ $parsed['error'] }}</p>
                @elseif ($parsed['result'])
                    @php($table = $parsed['result']['table'])
                    <div class="rounded-md border border-line p-3 text-sm" aria-live="polite" data-goods-result>
                        <p class="text-ink">{{ trans_choice('agreements.goods.rows_count', count($table['rows']), ['count' => count($table['rows'])]) }} · {{ __('agreements.goods.columns.net') }}: <span class="tabular-nums">{{ $money($table['net'], $currency) }}</span> · {{ __('agreements.goods.columns.vat') }}: <span class="tabular-nums">{{ $money($table['vat'], $currency) }}</span> · <span class="font-semibold">{{ __('agreements.goods.columns.gross') }}: <span class="tabular-nums">{{ $money($table['gross'], $currency) }}</span></span></p>
                        @if ($parsed['result']['skipped'] > 0)
                            <p class="mt-1 text-xs text-muted">{{ trans_choice('agreements.goods.skipped', $parsed['result']['skipped'], ['count' => $parsed['result']['skipped']]) }}</p>
                        @endif
                        @if ($parsed['result']['warnings'] !== [])
                            <ul class="mt-2 space-y-1 text-xs text-brand-800" data-goods-warnings>
                                @foreach ($parsed['result']['warnings'] as $warning)
                                    <li wire:key="warning-{{ $loop->index }}"><x-icon name="warning" class="inline size-3.5" /> {{ __('agreements.goods.warning', ['row' => $warning['row'], 'column' => __('agreements.goods.columns.'.$warning['field']), 'file' => $money($warning['file'], $currency), 'calculated' => $money($warning['calculated'], $currency)]) }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @endif

                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="cancel" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                    <button type="button" wire:click="import" class="btn btn-primary" wire:loading.attr="disabled" @disabled($parsed['result'] === null) data-action="import-goods">{{ $lines !== null ? __('agreements.goods.replace') : __('agreements.goods.import') }}</button>
                </div>
            </div>
        @endif
    @endcan
</section>
