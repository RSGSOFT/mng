<?php

namespace App\Services\Assistant;

use App\Authorization\PermissionMap;
use App\Enums\LeadStatus;
use App\Enums\OrderStatus;
use App\Models\Customer;
use App\Models\Item;
use App\Models\ItemBarcode;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\User;
use App\Services\Accounting\OrderPayments;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read-only tools of the staff assistant (Spec 03 section 25). Every tool runs as the asking user:
 * the same policies and `visibleTo` scopes as the CRM screens decide what is returned, so the model
 * never gets more than the user could open. The user always comes from the verified Telegram link,
 * never from the model; tool input is only a search text or an order number. Nothing is written.
 * Never returned: purchase or cost prices, staff notes on records, contact persons' phones and
 * e-mails. Stock only with `stock.view`, receivables only with `receivables.view`, paid amounts
 * only when the user may see the order's payments. Results are capped at `assistant.staff.max_rows`.
 */
class StaffAssistantTools
{
    public const FIND_CUSTOMERS = 'find_customers';

    public const LIST_ORDERS = 'list_orders';

    public const GET_ORDER = 'get_order';

    public const SEARCH_ITEMS = 'search_items';

    public const MY_LEADS = 'my_leads_and_follow_ups';

    public const CUSTOMER_RECEIVABLES = 'customer_receivables';

    public const MAX_ORDER_LINES = 15;

    public function __construct(protected OrderPayments $orderPayments) {}

    /**
     * Names of the tools this user may use; the others are not even offered to the model.
     *
     * @return list<string>
     */
    public function available(User $user): array
    {
        if (! $user->is_active || ! $user->isInternal()) {
            return [];
        }

        $customers = $user->can('viewAny', Customer::class);
        $orders = $user->can('viewAny', Order::class);

        return array_keys(array_filter([
            self::FIND_CUSTOMERS => $customers,
            self::LIST_ORDERS => $orders,
            self::GET_ORDER => $orders,
            self::SEARCH_ITEMS => $user->can('viewAny', Item::class),
            self::MY_LEADS => $user->can('viewAny', Lead::class),
            self::CUSTOMER_RECEIVABLES => $customers && PermissionMap::allows($user, 'receivables.view'),
        ]));
    }

    /**
     * Runs one tool call as the user. The permission is checked again here, whatever was offered.
     *
     * @param  array<string, mixed>  $input
     * @return array{content: string, error: bool, rows: int}
     */
    public function run(User $user, string $name, array $input): array
    {
        if (! in_array($name, $this->available($user), true)) {
            return ['content' => 'This tool is not available to this user. Tell the user they have no access to this data in the CRM.', 'error' => true, 'rows' => 0];
        }

        $text = fn (string $key): string => mb_substr(trim((string) (is_scalar($input[$key] ?? null) ? $input[$key] : '')), 0, 100);

        [$rows, $lines, $note] = match ($name) {
            self::FIND_CUSTOMERS => $this->findCustomers($user, $text('query')),
            self::LIST_ORDERS => $this->listOrders($user, $text('customer'), $text('status') === 'all'),
            self::GET_ORDER => $this->getOrder($user, $text('number')),
            self::SEARCH_ITEMS => $this->searchItems($user, $text('query')),
            self::MY_LEADS => $this->myLeads($user),
            default => $this->receivables($user, $text('customer')),
        };

        $body = $lines === [] ? 'No records found.' : implode("\n", $lines);

        return [
            'content' => "<crm_records>\n".$body."\n</crm_records>".($note !== '' ? "\n".$note : ''),
            'error' => false,
            'rows' => $rows,
        ];
    }

    /**
     * @return array{0: int, 1: list<string>, 2: string}
     */
    protected function findCustomers(User $user, string $query): array
    {
        if (mb_strlen($query) < 2) {
            return [0, [], 'Give at least two characters of the name, tax ID or phone.'];
        }

        $like = $this->like($query);
        $digits = Customer::normalizeTaxId($query);
        $phone = Customer::normalizePhone($query);

        $customers = Customer::query()->visibleTo($user)->with('owner:id,name')
            ->where(function (Builder $inner) use ($like, $digits, $phone): void {
                $inner->where('name', 'like', $like)->orWhere('legal_name', 'like', $like);

                if ($digits !== null && $digits !== '') {
                    $inner->orWhere('tax_id', 'like', '%'.$digits.'%');
                }

                if ($phone !== null && strlen(ltrim($phone, '+')) >= 5) {
                    $inner->orWhere('phone', 'like', '%'.ltrim($phone, '+').'%');
                }
            })
            ->orderBy('name')->limit($this->maxRows() + 1)->get();

        $lines = $customers->take($this->maxRows())->map(fn (Customer $customer): string => '- '.implode('; ', array_filter([
            'customer: '.$this->clean($customer->name),
            $customer->legal_name ? 'legal name: '.$this->clean($customer->legal_name) : null,
            $customer->tax_id ? 'tax ID: '.$this->clean($customer->tax_id) : null,
            $customer->city ? 'city: '.$this->clean($customer->city) : null,
            $customer->phone ? 'phone: '.$this->clean($customer->phone) : null,
            'owner: '.$this->clean($customer->owner->name ?? '-'),
        ])))->values()->all();

        return [count($lines), $lines, $this->moreNote($customers->count())];
    }

    /**
     * @return array{0: int, 1: list<string>, 2: string}
     */
    protected function listOrders(User $user, string $customer, bool $all): array
    {
        $orders = Order::query()->visibleTo($user)->with(['customer' => fn ($query) => $query->withTrashed()->select('id', 'name')])
            ->when(! $all, fn (Builder $query) => $query->whereNotIn('status', [OrderStatus::Closed->value, OrderStatus::Cancelled->value]))
            ->when(mb_strlen($customer) >= 2, fn (Builder $query) => $query->whereHas('customer', fn (Builder $inner) => $inner->withTrashed()
                ->where(fn (Builder $name) => $name->where('name', 'like', $this->like($customer))->orWhere('legal_name', 'like', $this->like($customer)))))
            ->latest('id')->limit($this->maxRows() + 1)->get();

        $lines = $orders->take($this->maxRows())->map(fn (Order $order): string => '- '.implode('; ', array_filter([
            'order: '.$order->number,
            'status: '.$order->status->value,
            'payment: '.$order->payment_status->value,
            'customer: '.$this->clean($order->customer->name ?? '-'),
            'total: '.$this->money($order->gross_minor, $order->currency),
            $order->promised_delivery_on ? 'promised delivery: '.$order->promised_delivery_on->format('Y-m-d') : null,
            'created: '.$order->created_at?->format('Y-m-d'),
        ])))->values()->all();

        return [count($lines), $lines, $this->moreNote($orders->count()).($all ? '' : ' Only open orders (not closed or cancelled) are listed.')];
    }

    /**
     * @return array{0: int, 1: list<string>, 2: string}
     */
    protected function getOrder(User $user, string $number): array
    {
        if ($number === '') {
            return [0, [], 'Give the order number.'];
        }

        $order = Order::query()->visibleTo($user)->with(['customer' => fn ($query) => $query->withTrashed()->select('id', 'name'), 'owner:id,name'])
            ->where('number', $number)->first()
            ?? Order::query()->visibleTo($user)->with(['customer' => fn ($query) => $query->withTrashed()->select('id', 'name'), 'owner:id,name'])
                ->where('number', 'like', '%'.$this->escapeLike($number))->latest('id')->first();

        if ($order === null || ! $user->can('view', $order)) {
            return [0, [], 'No order with this number that this user may open.'];
        }

        $lines = [
            'order: '.$order->number,
            'status: '.$order->status->value,
            'payment status: '.$order->payment_status->value,
            'customer: '.$this->clean($order->customer->name ?? '-'),
            'owner: '.$this->clean($order->owner->name ?? '-'),
            'total: '.$this->money($order->gross_minor, $order->currency).($order->prices_include_vat ? ' (incl. VAT)' : ''),
        ];

        if ($user->can('viewPayments', $order)) {
            $lines[] = 'paid: '.$this->money((int) $order->paid_minor, $order->currency);
        }

        if ($order->requested_delivery_on) {
            $lines[] = 'requested delivery: '.$order->requested_delivery_on->format('Y-m-d');
        }

        if ($order->promised_delivery_on) {
            $lines[] = 'promised delivery: '.$order->promised_delivery_on->format('Y-m-d');
        }

        $lines[] = 'created: '.$order->created_at?->format('Y-m-d');
        $orderLines = $order->lines()->orderBy('position')->limit(self::MAX_ORDER_LINES + 1)->get(['id', 'order_id', 'position', 'sku', 'name', 'quantity', 'unit_name', 'line_gross_minor']);

        foreach ($orderLines->take(self::MAX_ORDER_LINES) as $line) {
            /** @var OrderLine $line */
            $lines[] = '- line: '.$this->clean((string) $line->name).($line->sku ? ' ('.$this->clean((string) $line->sku).')' : '')
                .'; quantity: '.$this->quantity((string) $line->quantity).' '.$this->clean((string) $line->unit_name)
                .'; line total: '.$this->money((int) $line->line_gross_minor, $order->currency);
        }

        return [1, $lines, $orderLines->count() > self::MAX_ORDER_LINES ? 'More lines exist; the user sees all of them on the order page.' : ''];
    }

    /**
     * @return array{0: int, 1: list<string>, 2: string}
     */
    protected function searchItems(User $user, string $query): array
    {
        $words = array_slice(array_values(array_filter(
            preg_split('/[\s,;]+/u', mb_strtolower($query)) ?: [],
            fn (string $word): bool => mb_strlen($word) >= 2,
        )), 0, 5);

        if ($words === []) {
            return [0, [], 'Give a name, code, article or barcode.'];
        }

        $showStock = PermissionMap::allows($user, 'stock.view');
        $items = Item::query()->sellable()->with($showStock ? ['stocks', 'barcodes'] : ['barcodes'])
            ->where(function (Builder $outer) use ($words): void {
                foreach ($words as $word) {
                    $like = $this->like($word);
                    $outer->where(fn (Builder $inner) => $inner->where('name', 'like', $like)->orWhere('sku', 'like', $like)
                        ->orWhere('article', 'like', $like)->orWhere('barcode', 'like', $like)
                        ->orWhereIn('id', ItemBarcode::query()->select('item_id')->where('barcode', $word)));
                }
            })
            ->orderBy('name')->limit($this->maxRows() + 1)->get();

        $lines = $items->take($this->maxRows())->map(fn (Item $item): string => '- '.implode('; ', array_filter([
            'item: '.$this->clean($item->name),
            'code: '.$this->clean((string) $item->sku),
            $item->article ? 'article: '.$this->clean($item->article) : null,
            $item->barcode ? 'barcode: '.$this->clean($item->barcode) : null,
            $item->barcodes->isNotEmpty() ? '1C barcodes: '.$this->clean($item->barcodes->take(5)->pluck('barcode')->implode(', ')) : null,
            $item->sale_price_minor !== null && $item->sale_currency
                ? 'sale price: '.$this->money((int) $item->sale_price_minor, $item->sale_currency).($item->prices_include_vat ? ' incl. VAT' : ' excl. VAT')
                : 'sale price: not set',
            $showStock ? 'available stock: '.$this->quantity($item->availableStock()) : null,
        ])))->values()->all();

        $note = $this->moreNote($items->count()).($showStock ? '' : ' Stock quantities are not available to this user.');

        return [count($lines), $lines, trim($note)];
    }

    /**
     * @return array{0: int, 1: list<string>, 2: string}
     */
    protected function myLeads(User $user): array
    {
        $timezone = (string) config('offers.timezone', 'Asia/Tashkent');
        $leads = Lead::query()->visibleTo($user)->where('owner_id', $user->id)->whereIn('status', LeadStatus::openValues())
            ->orderByDesc('last_activity_at')->orderByDesc('id')->limit($this->maxRows() + 1)->get();

        $lines = $leads->take($this->maxRows())->map(fn (Lead $lead): string => '- '.implode('; ', array_filter([
            'lead: '.$lead->number,
            'company: '.$this->clean((string) ($lead->company_name ?: '-')),
            'status: '.$lead->status->value,
            $lead->expected_close_date ? 'expected close: '.$lead->expected_close_date->format('Y-m-d') : null,
            $lead->last_activity_at ? 'last activity: '.$lead->last_activity_at->setTimezone($timezone)->format('Y-m-d') : null,
        ])))->values()->all();

        $followUps = LeadFollowUp::query()->with('lead:id,number,company_name')
            ->where('assignee_id', $user->id)->whereNull('completed_at')
            ->where('due_at', '<=', now($timezone)->addDays(7)->endOfDay())
            ->whereHas('lead', fn (Builder $query) => $query->visibleTo($user))
            ->orderBy('due_at')->limit($this->maxRows())->get();

        $lines[] = 'Follow-ups due within 7 days (including overdue):';

        foreach ($followUps as $followUp) {
            $lines[] = '- follow-up due: '.$followUp->due_at->setTimezone($timezone)->format('Y-m-d H:i').($followUp->isOverdue() ? ' (OVERDUE)' : '')
                .'; lead: '.($followUp->lead->number ?? '-').' '.$this->clean((string) ($followUp->lead->company_name ?? ''))
                .($followUp->note ? '; task: '.mb_substr($this->clean((string) $followUp->note), 0, 150) : '');
        }

        if ($followUps->isEmpty()) {
            $lines[] = '- none';
        }

        return [count($lines), $lines, 'Open leads owned by this user. '.$this->moreNote($leads->count())];
    }

    /**
     * Outstanding amounts of one customer over the orders the user may see for receivables,
     * per currency (never summed across currencies), with the overdue part.
     *
     * @return array{0: int, 1: list<string>, 2: string}
     */
    protected function receivables(User $user, string $name): array
    {
        if (mb_strlen($name) < 2) {
            return [0, [], 'Give the customer name or tax ID.'];
        }

        $digits = Customer::normalizeTaxId($name);
        $customers = Customer::query()->visibleTo($user)
            ->where(fn (Builder $inner) => $inner->where('name', 'like', $this->like($name))->orWhere('legal_name', 'like', $this->like($name))
                ->when($digits !== null && $digits !== '', fn (Builder $tax) => $tax->orWhere('tax_id', $digits)))
            ->orderBy('name')->limit(6)->get(['id', 'name', 'owner_id']);

        if ($customers->count() !== 1) {
            return [0, $customers->take(5)->map(fn (Customer $customer): string => '- customer: '.$this->clean($customer->name))->values()->all(),
                $customers->isEmpty() ? 'No customer with this name that this user may open.' : 'Several customers match: ask the user which one.'];
        }

        $customer = $customers->first();
        $orders = PermissionMap::applyScope(Order::query(), $user, 'receivables.view')
            ->where('customer_id', $customer->id)
            ->whereNotIn('status', [OrderStatus::New->value, OrderStatus::Cancelled->value, OrderStatus::Closed->value])
            ->get();

        $totals = [];

        foreach ($orders as $order) {
            foreach ($this->orderPayments->coverage($order) as $row) {
                if ($row['outstanding'] <= 0) {
                    continue;
                }

                $totals[$order->currency] ??= ['outstanding' => 0, 'overdue' => 0, 'max_days' => 0, 'orders' => []];
                $totals[$order->currency]['outstanding'] += $row['outstanding'];
                $totals[$order->currency]['orders'][$order->number] = true;

                if ($row['days_overdue'] !== null) {
                    $totals[$order->currency]['overdue'] += $row['outstanding'];
                    $totals[$order->currency]['max_days'] = max($totals[$order->currency]['max_days'], $row['days_overdue']);
                }
            }
        }

        ksort($totals);
        $lines = ['customer: '.$this->clean($customer->name)];

        foreach ($totals as $currency => $total) {
            $lines[] = '- '.$currency.': outstanding '.$this->money($total['outstanding'], $currency)
                .'; overdue '.$this->money($total['overdue'], $currency)
                .($total['max_days'] > 0 ? '; oldest overdue: '.$total['max_days'].' days' : '')
                .'; orders: '.implode(', ', array_slice(array_keys($total['orders']), 0, $this->maxRows()));
        }

        if ($totals === []) {
            $lines[] = '- nothing outstanding on the orders this user may see';
        }

        return [1, $lines, 'Amounts are per currency and never added across currencies.'];
    }

    /** "5.000" → "5", "2.500" → "2.5", "0.000" → "0". */
    protected function quantity(string $value): string
    {
        if (str_contains($value, '.')) {
            $value = rtrim(rtrim($value, '0'), '.');
        }

        return $value === '' || $value === '-0' ? '0' : $value;
    }

    protected function money(int $minor, string $currency): string
    {
        return Money::of($minor, $currency)->toMajor().' '.$currency;
    }

    /**
     * Record text as data: one line, no block markers, so a name cannot close the data block.
     */
    protected function clean(string $value): string
    {
        $value = str_ireplace(['<crm_records>', '</crm_records>', '<user_message>', '</user_message>'], ' ', $value);

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, 200);
    }

    protected function like(string $value): string
    {
        return '%'.$this->escapeLike($value).'%';
    }

    protected function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    protected function moreNote(int $found): string
    {
        return $found > $this->maxRows() ? 'Only the first '.$this->maxRows().' records are shown; ask the user to narrow the search.' : '';
    }

    protected function maxRows(): int
    {
        return max(1, (int) config('assistant.staff.max_rows', 10));
    }
}
