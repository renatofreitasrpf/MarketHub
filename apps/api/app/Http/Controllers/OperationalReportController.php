<?php

namespace App\Http\Controllers;

use App\Enums\PaymentStatus;
use App\Http\Resources\StoreInventoryResource;
use App\Models\Store;
use App\Models\StoreProduct;
use App\ValueObjects\InventoryQuantity;
use App\ValueObjects\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperationalReportController extends Controller
{
    public function sales(Request $request, Store $store): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $channels = $filters['channel'] === 'all'
            ? ['online', 'pos']
            : [$filters['channel']];
        $channelTotals = [
            'online' => ['transactions' => 0, 'revenue' => Money::zero()],
            'pos' => ['transactions' => 0, 'revenue' => Money::zero()],
        ];
        $daily = [];

        foreach ($channels as $channel) {
            foreach ($this->dailySales($store, $channel, $filters) as $row) {
                $date = $row->sales_date;
                $transactions = (int) $row->transactions;
                $revenue = Money::fromDecimal((string) $row->revenue);
                $channelTotals[$channel]['transactions'] += $transactions;
                $channelTotals[$channel]['revenue'] = $channelTotals[$channel]['revenue']->plus($revenue);

                $daily[$date] ??= $this->emptyDailyTotals($date);
                $daily[$date]['transactions'] += $transactions;
                $daily[$date]['revenue'] = $daily[$date]['revenue']->plus($revenue);
                $daily[$date]['channels'][$channel]['transactions'] += $transactions;
                $daily[$date]['channels'][$channel]['revenue'] = $daily[$date]['channels'][$channel]['revenue']
                    ->plus($revenue);
            }
        }

        ksort($daily);

        return response()->json([
            'data' => [
                'period' => [
                    'from' => $filters['from']->toDateString(),
                    'to' => $filters['to']->toDateString(),
                ],
                'filters' => [
                    'channel' => $filters['channel'],
                    'cashier_id' => $filters['cashier_id'],
                ],
                'totals' => [
                    'transactions' => array_sum(array_column($channelTotals, 'transactions')),
                    'revenue' => $channelTotals['online']['revenue']
                        ->plus($channelTotals['pos']['revenue'])
                        ->toDecimal(),
                ],
                'channels' => $this->serializeTotals($channelTotals),
                'daily' => array_values(array_map(
                    fn (array $totals): array => $this->serializeDailyTotals($totals),
                    $daily,
                )),
            ],
        ]);
    }

    public function topProducts(Request $request, Store $store): JsonResponse
    {
        $filters = $this->validatedFilters($request);
        $limit = $request->validate([
            'limit' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ])['limit'] ?? 10;
        $queries = [];

        if (in_array($filters['channel'], ['all', 'online'], true)) {
            $queries[] = DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->where('orders.store_id', $store->id)
                ->where('orders.payment_status', PaymentStatus::Paid->value)
                ->whereBetween('orders.created_at', [$filters['from'], $filters['to']])
                ->select('order_items.product_id', 'order_items.product_name', 'order_items.product_sku')
                ->selectRaw(
                    'ROUND(SUM(order_items.quantity), 3) as quantity, '
                    .'ROUND(SUM(order_items.line_total), 2) as revenue',
                )
                ->groupBy('order_items.product_id', 'order_items.product_name', 'order_items.product_sku');
        }

        if (in_array($filters['channel'], ['all', 'pos'], true)) {
            $queries[] = DB::table('pos_sale_items')
                ->join('pos_sales', 'pos_sales.id', '=', 'pos_sale_items.pos_sale_id')
                ->where('pos_sales.store_id', $store->id)
                ->whereBetween('pos_sales.created_at', [$filters['from'], $filters['to']])
                ->when(
                    $filters['cashier_id'] !== null,
                    fn ($query) => $query->where('pos_sales.cashier_id', $filters['cashier_id']),
                )
                ->select(
                    'pos_sale_items.product_id',
                    'pos_sale_items.product_name',
                    'pos_sale_items.product_sku',
                )
                ->selectRaw(
                    'ROUND(SUM(pos_sale_items.quantity), 3) as quantity, '
                    .'ROUND(SUM(pos_sale_items.line_total), 2) as revenue',
                )
                ->groupBy(
                    'pos_sale_items.product_id',
                    'pos_sale_items.product_name',
                    'pos_sale_items.product_sku',
                );
        }

        $query = array_shift($queries);
        foreach ($queries as $additionalQuery) {
            $query->unionAll($additionalQuery);
        }

        $products = DB::query()
            ->fromSub($query, 'product_sales')
            ->select('product_id', 'product_name', 'product_sku')
            ->selectRaw(
                'ROUND(SUM(quantity), 3) as quantity, ROUND(SUM(revenue), 2) as revenue',
            )
            ->groupBy('product_id', 'product_name', 'product_sku')
            ->orderByDesc('revenue')
            ->orderBy('product_name')
            ->limit($limit)
            ->get()
            ->map(fn (object $product): array => [
                'product_id' => (int) $product->product_id,
                'name' => $product->product_name,
                'sku' => $product->product_sku,
                'quantity' => InventoryQuantity::from((string) $product->quantity)->toDecimal(),
                'revenue' => Money::fromDecimal((string) $product->revenue)->toDecimal(),
            ]);

        return response()->json([
            'data' => [
                'period' => [
                    'from' => $filters['from']->toDateString(),
                    'to' => $filters['to']->toDateString(),
                ],
                'filters' => [
                    'channel' => $filters['channel'],
                    'cashier_id' => $filters['cashier_id'],
                ],
                'products' => $products,
            ],
        ]);
    }

    public function inventory(Request $request, Store $store): JsonResponse
    {
        $perPage = $request->validate([
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ])['per_page'] ?? 20;

        $storeProducts = StoreProduct::query()
            ->join('products', 'products.id', '=', 'store_products.product_id')
            ->where('store_products.store_id', $store->id)
            ->where('store_products.is_active', true)
            ->select('store_products.*')
            ->with(['product:id,sku,name,unit', 'inventory']);
        $lowStock = (clone $storeProducts)
            ->where(fn (Builder $query) => $query
                ->whereDoesntHave('inventory')
                ->orWhereHas(
                    'inventory',
                    fn (Builder $inventory) => $inventory->whereColumn(
                        'on_hand',
                        '<=',
                        'low_stock_threshold',
                    ),
                ));
        $lowStockCount = (clone $lowStock)->count('store_products.id');
        $items = $lowStock
            ->orderBy('products.name')
            ->paginate($perPage)
            ->withQueryString();

        return response()->json([
            'data' => [
                'active_offer_count' => (clone $storeProducts)->count('store_products.id'),
                'low_stock_count' => $lowStockCount,
                'items' => $items->getCollection()
                    ->map(fn (StoreProduct $offer): array => (new StoreInventoryResource($offer))->toArray($request))
                    ->values(),
            ],
            'meta' => [
                'current_page' => $items->currentPage(),
                'last_page' => $items->lastPage(),
                'per_page' => $items->perPage(),
                'total' => $items->total(),
            ],
        ]);
    }

    /**
     * @return array{
     *     from: CarbonImmutable,
     *     to: CarbonImmutable,
     *     channel: string,
     *     cashier_id: int|null
     * }
     */
    private function validatedFilters(Request $request): array
    {
        $filters = $request->validate([
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'channel' => ['sometimes', Rule::in(['all', 'online', 'pos'])],
            'cashier_id' => ['sometimes', 'integer', 'min:1'],
        ]);
        $from = CarbonImmutable::parse(
            $filters['from'] ?? now()->startOfMonth()->toDateString(),
        )->startOfDay();
        $to = CarbonImmutable::parse(
            $filters['to'] ?? now()->toDateString(),
        )->endOfDay();

        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages([
                'to' => 'The end date must be on or after the start date.',
            ]);
        }

        if ($from->diffInDays($to->startOfDay()) > 365) {
            throw ValidationException::withMessages([
                'from' => 'The report period may not exceed 366 days.',
            ]);
        }

        $channel = $filters['channel'] ?? 'all';
        $cashierId = isset($filters['cashier_id']) ? (int) $filters['cashier_id'] : null;

        if ($cashierId !== null && $channel !== 'pos') {
            throw ValidationException::withMessages([
                'cashier_id' => 'A cashier filter requires the POS channel.',
            ]);
        }

        return [
            'from' => $from,
            'to' => $to,
            'channel' => $channel,
            'cashier_id' => $cashierId,
        ];
    }

    private function dailySales(Store $store, string $channel, array $filters): Collection
    {
        $table = $channel === 'online' ? 'orders' : 'pos_sales';
        $query = DB::table($table)
            ->where('store_id', $store->id)
            ->whereBetween('created_at', [$filters['from'], $filters['to']]);

        if ($channel === 'online') {
            $query->where('payment_status', PaymentStatus::Paid->value);
        } elseif ($filters['cashier_id'] !== null) {
            $query->where('cashier_id', $filters['cashier_id']);
        }

        return $query
            ->selectRaw(
                'DATE(created_at) as sales_date, COUNT(*) as transactions, '
                .'ROUND(COALESCE(SUM(total), 0), 2) as revenue',
            )
            ->groupByRaw('DATE(created_at)')
            ->get();
    }

    private function emptyDailyTotals(string $date): array
    {
        return [
            'date' => $date,
            'transactions' => 0,
            'revenue' => Money::zero(),
            'channels' => [
                'online' => ['transactions' => 0, 'revenue' => Money::zero()],
                'pos' => ['transactions' => 0, 'revenue' => Money::zero()],
            ],
        ];
    }

    private function serializeTotals(array $totals): array
    {
        return array_map(fn (array $channel): array => [
            'transactions' => $channel['transactions'],
            'revenue' => $channel['revenue']->toDecimal(),
        ], $totals);
    }

    private function serializeDailyTotals(array $totals): array
    {
        return [
            'date' => $totals['date'],
            'transactions' => $totals['transactions'],
            'revenue' => $totals['revenue']->toDecimal(),
            'channels' => $this->serializeTotals($totals['channels']),
        ];
    }
}
