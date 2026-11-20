<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Models\WarehouseCell;
use App\Services\Stock\CellStorage;
use App\Support\Labels\BarcodeSvg;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Cell label print sheet (Spec 06 section 33): one page per cell at the label size (@page) with the
 * cell code, the warehouse name and a Code 128 barcode of the code. The browser prints it through
 * the Windows driver of the label printer, like the price-tag sheet.
 */
class CellLabelController extends Controller
{
    public const MAX_LABELS = 500;

    public const DEFAULT_WIDTH_MM = 58;

    public const DEFAULT_HEIGHT_MM = 40;

    public function __invoke(Request $request): View
    {
        Gate::authorize('viewAny', WarehouseCell::class);

        $input = $request->validate([
            'warehouse' => ['required', 'integer'],
            'cells' => ['nullable', 'array', 'max:'.self::MAX_LABELS],
            'cells.*' => ['integer'],
            'search' => ['nullable', 'string', 'max:'.CellStorage::CODE_MAX],
            'width' => ['nullable', 'integer'],
            'height' => ['nullable', 'integer'],
        ]);

        $warehouse = Warehouse::query()->findOrFail((int) $input['warehouse']);
        $width = min(150, max(25, (int) ($input['width'] ?? self::DEFAULT_WIDTH_MM)));
        $height = min(150, max(15, (int) ($input['height'] ?? self::DEFAULT_HEIGHT_MM)));
        $search = CellStorage::normalizeCode((string) ($input['search'] ?? ''));
        $ids = array_map('intval', $input['cells'] ?? []);

        $cells = WarehouseCell::query()
            ->where('warehouse_id', $warehouse->id)
            ->when($ids !== [], fn (Builder $query) => $query->whereKey($ids), fn (Builder $query) => $query->where('is_active', true))
            ->when($search !== '', fn (Builder $query) => $query->where('code', 'like', '%'.$search.'%'))
            ->orderBy('code')
            ->limit(self::MAX_LABELS)
            ->pluck('code');

        return view('labels.cell-sheet', [
            'warehouse' => $warehouse,
            'width' => $width,
            'height' => $height,
            'labels' => $cells->map(fn (string $code): array => [
                'code' => $code,
                'barcode' => BarcodeSvg::render('code128', $code),
                'font_mm' => $this->codeFontSize($code, $width, $height),
            ])->all(),
            'backUrl' => route('cells.index', ['warehouse' => $warehouse->id]),
        ]);
    }

    /** Largest type (mm) at which the code still fits the label width; bold Arial is about 0.62 em per character. */
    protected function codeFontSize(string $code, int $width, int $height): float
    {
        return round(max(2.5, min($height * 0.3, ($width - 4) / (max(1, strlen($code)) * 0.62))), 1);
    }
}
