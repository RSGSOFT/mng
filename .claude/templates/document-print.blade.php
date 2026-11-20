{{--
    TEMPLATE: printable document. Mirrors resources/views/documents/order.blade.php and invoice/offer.
    Copy to resources/views/documents/{widget}.blade.php. It is NOT a page: the controller renders it
    through App\Documents\DocumentRenderer::print(), which wraps it in layouts/print (A4 sheet, toolbar
    with back link, document-language picker and Print button hidden on paper):

        public function __invoke(Request $request, Widget $widget, DocumentRenderer $renderer): View
        {
            Gate::authorize('print', $widget);
            $language = DocumentLanguage::resolve($request->query('lang'), $widget);

            return $renderer->print('documents.widget', [
                'widget' => $widget->load([...]),
                'seller' => CompanyProfile::seller($language),
            ], $language, __('documents.widget.title', [], $language->value).' '.$widget->number, route('widgets.show', $widget));
        }
    Route: Route::get('/widgets/{widget}/print', WidgetPrintController::class)->name('widgets.print')->can('print', 'widget');
    Detail page button: <a href="{{ route('widgets.print', $widget) }}" target="_blank" rel="noopener" class="btn btn-secondary">.

    Document rules:
    - Rendered in the DOCUMENT language (customer preference / ?lang=), independent of the UI language.
      Labels only from lang/{uz,ru,en}/documents.php; values formatted with $doc (App\Documents\DocumentFormatter):
      $doc->date(), ->dateTime(), ->quantity(), ->percent(), ->money($major, $currency), ->amountInWords().
    - Black-and-white safe: text-black, border-black, no brand colours, no meaning by colour or shade.
    - Snapshot data only (the record's frozen lines/amounts), never live catalogue prices.
    - .print-avoid-break on totals, signature blocks and multi-line rows. Base size text-[12.5px].
    - No scripts. Inline <style> only in layouts/print (with nonce); here use utilities.
--}}
@php
    $currency = $widget->currency;
    $m = fn (int $minor): string => $doc->money(\App\Support\Money::of($minor, $currency)->toMajor(), $currency);
@endphp
<article class="space-y-5 text-[12.5px] leading-snug text-black" data-widget-document>
    <header class="flex items-start justify-between gap-6 border-b-2 border-black pb-4">
        <div class="flex items-center gap-4">
            <img src="{{ \App\Models\Setting::logoUrl() }}" alt="{{ $seller['name'] }}" width="64" height="64" class="size-16 object-contain">
            <div>
                <p class="text-base font-semibold">{{ $seller['name'] }}</p>
                @if ($seller['address']) <p>{{ $seller['address'] }}</p> @endif
                @if ($seller['tax_id']) <p>{{ __('documents.tax_id') }}: {{ $seller['tax_id'] }}</p> @endif
            </div>
        </div>
        <div class="text-right">
            <h1 class="text-xl font-bold tracking-tight uppercase">{{ __('documents.widget.title') }}</h1>
            <p class="mt-1">{{ __('documents.number') }} <span class="font-semibold">{{ $widget->number }}</span></p>
            <p>{{ __('documents.widget.date') }}: {{ $doc->date($widget->created_at) }}</p>
        </div>
    </header>

    <section class="grid grid-cols-2 gap-6">
        <div>
            <p class="text-xs font-semibold tracking-wide uppercase">{{ __('documents.seller') }}</p>
            <p class="font-semibold">{{ $seller['name'] }}</p>
        </div>
        <div>
            <p class="text-xs font-semibold tracking-wide uppercase">{{ __('documents.buyer') }}</p>
            <p class="font-semibold">{{ $widget->customer?->legal_name ?? $widget->customer?->name }}</p>
            @if ($widget->customer?->tax_id) <p>{{ __('documents.tax_id') }}: {{ $widget->customer->tax_id }}</p> @endif
        </div>
    </section>

    <table class="w-full border-collapse">
        <thead>
            <tr class="text-left text-xs font-semibold">
                <th scope="col" class="border border-black px-2 py-1.5">{{ __('documents.line_no') }}</th>
                <th scope="col" class="border border-black px-2 py-1.5">{{ __('documents.item') }}</th>
                <th scope="col" class="border border-black px-2 py-1.5 text-right">{{ __('documents.qty') }}</th>
                <th scope="col" class="border border-black px-2 py-1.5">{{ __('documents.unit') }}</th>
                <th scope="col" class="border border-black px-2 py-1.5 text-right">{{ __('documents.unit_price') }}</th>
                <th scope="col" class="border border-black px-2 py-1.5 text-right">{{ __('documents.amount') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($widget->lines as $line)
                <tr class="print-avoid-break align-top">
                    <td class="border border-black px-2 py-1.5 whitespace-nowrap">{{ $loop->iteration }}</td>
                    <td class="border border-black px-2 py-1.5">
                        <span class="font-semibold">{{ $line->name }}</span>
                        <span class="block text-[11px]">{{ $line->sku }}</span>
                    </td>
                    <td class="border border-black px-2 py-1.5 text-right whitespace-nowrap">{{ $doc->quantity((string) $line->quantity) }}</td>
                    <td class="border border-black px-2 py-1.5">{{ $line->unit_name }}</td>
                    <td class="border border-black px-2 py-1.5 text-right whitespace-nowrap">{{ $m($line->unit_price_minor) }}</td>
                    <td class="border border-black px-2 py-1.5 text-right whitespace-nowrap">{{ $m($line->line_gross_minor) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <section class="print-avoid-break ml-auto w-full max-w-sm space-y-1" data-print-totals>
        <div class="flex justify-between gap-4"><span>{{ __('documents.subtotal') }}</span><span class="whitespace-nowrap">{{ $m($widget->net_minor) }}</span></div>
        <div class="flex justify-between gap-4"><span>{{ __('documents.vat') }}</span><span class="whitespace-nowrap">{{ $m($widget->vat_minor) }}</span></div>
        <div class="flex justify-between gap-4 border-t-2 border-black pt-1 font-bold"><span>{{ __('documents.total_with_vat') }}</span><span class="whitespace-nowrap">{{ $m($widget->gross_minor) }}</span></div>
        <p><span class="font-semibold">{{ __('documents.amount_in_words_label') }}:</span> {{ $doc->amountInWords(\App\Support\Money::of($widget->gross_minor, $currency)->toMajor(), $currency) }}</p>
    </section>

    <section class="grid grid-cols-2 gap-6 pt-6 print-avoid-break">
        <div>
            <p class="font-semibold">{{ __('documents.seller') }}</p>
            <p class="mt-8 border-b border-black">&nbsp;</p>
            <p class="text-[11px]">{{ __('documents.signature') }}</p>
        </div>
        <div>
            <p class="font-semibold">{{ __('documents.buyer') }}</p>
            <p class="mt-8 border-b border-black">&nbsp;</p>
            <p class="text-[11px]">{{ __('documents.signature') }}</p>
        </div>
    </section>
</article>
