<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('partials.head', ['title' => __('cells.labels.title')])
    <style nonce="{{ Vite::cspNonce() }}">
        @page { size: {{ $width }}mm {{ $height }}mm; margin: 0; }

        .label-page {
            display: flex;
            flex-direction: column;
            align-items: stretch;
            justify-content: space-between;
            box-sizing: border-box;
            width: {{ $width }}mm;
            height: {{ $height }}mm;
            padding: 1.5mm 2mm;
            overflow: hidden;
            background: #fff;
            color: #000;
            font-family: Arial, Helvetica, sans-serif;
            text-align: center;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        .label-warehouse { flex: none; overflow: hidden; font-size: 2.6mm; line-height: 1.15; white-space: nowrap; text-overflow: ellipsis; }
        .label-code { flex: none; overflow: hidden; font-weight: 700; line-height: 1.1; white-space: nowrap; }
        .label-barcode { flex: 1 1 0; min-height: 0; margin-top: 1mm; }

        @media print {
            html, body { background: #fff !important; margin: 0; padding: 0; }
            .print-chrome { display: none !important; }
            .label-canvas { padding: 0 !important; display: block !important; }
            .label-page { margin: 0 !important; box-shadow: none !important; break-after: page; page-break-after: always; }
            .label-page:last-child { break-after: auto; page-break-after: auto; }
        }
    </style>
</head>
<body class="bg-canvas">
    <header class="print-chrome sticky top-0 z-10 border-b border-line bg-surface">
        <div class="mx-auto flex max-w-3xl flex-wrap items-center gap-3 px-4 py-3">
            <a href="{{ $backUrl }}" class="link text-sm">&larr; {{ __('common.back') }}</a>
            <span class="text-sm text-muted" data-cell-label-summary>{{ $warehouse->name }} · {{ __('cells.labels.count', ['count' => count($labels)]) }} · {{ $width }} × {{ $height }} mm</span>
            <div class="flex-1"></div>
            <button type="button" class="btn btn-primary" data-print-button><x-icon name="printer" class="size-4" /> {{ __('common.print.print_button') }}</button>
            <script nonce="{{ Vite::cspNonce() }}">document.querySelector('[data-print-button]').addEventListener('click', () => window.print());</script>
        </div>
        <p class="mx-auto max-w-3xl px-4 pb-2 text-xs text-muted">{{ __('cells.labels.hint', ['width' => $width, 'height' => $height]) }}</p>
    </header>

    <main class="label-canvas flex flex-col items-center gap-4 px-4 py-6">
        @forelse ($labels as $label)
            <div class="label-page shadow-md" data-cell-label="{{ $label['code'] }}">
                <div class="label-warehouse">{{ $warehouse->name }}</div>
                <div class="label-code" style="font-size: {{ $label['font_mm'] }}mm">{{ $label['code'] }}</div>
                @if ($label['barcode'] !== null)
                    <div class="label-barcode">{{ new \Illuminate\Support\HtmlString($label['barcode']) }}</div>
                @endif
            </div>
        @empty
            <p class="print-chrome text-sm text-muted">{{ __('cells.labels.empty') }}</p>
        @endforelse
    </main>
</body>
</html>
