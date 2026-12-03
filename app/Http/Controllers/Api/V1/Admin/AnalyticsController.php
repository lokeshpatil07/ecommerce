<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    public function overview(Request $request)
    {
        $from = $request->input('from') ? Carbon::parse($request->input('from'))->startOfDay() : now()->subDays(30)->startOfDay();
        $to = $request->input('to') ? Carbon::parse($request->input('to'))->endOfDay() : now()->endOfDay();

        $ordersQuery = Order::whereBetween('created_at', [$from, $to]);

        $totalRevenue = (float)$ordersQuery->whereIn('payment_status', ['paid'])->sum('grand_total');
        if ($totalRevenue === 0.0) {
            // Also count confirmed orders if payment status wasn't marked paid in dev/COD
            $totalRevenue = (float)$ordersQuery->whereIn('order_status', ['confirmed', 'processing', 'shipped', 'delivered'])->sum('grand_total');
        }

        $totalOrders = $ordersQuery->count();
        $totalProducts = Product::count();
        $activeProducts = Product::where('status', 'active')->count();
        $activeCampaigns = Campaign::where('status', 'active')->count();
        $lowStockCount = Inventory::whereColumn('available_quantity', '<=', 'low_stock_threshold')->count();
        $pendingReviews = Review::where('status', 'pending')->count();

        // Revenue by day
        $dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
        $dailyData = Order::whereBetween('created_at', [now()->subDays(6)->startOfDay(), now()->endOfDay()])
            ->selectRaw('DATE(created_at) as date, COUNT(*) as orders_count, SUM(grand_total) as day_revenue')
            ->groupBy(DB::raw('DATE(created_at)'))
            ->get()
            ->keyBy('date');

        $revenueByDay = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = now()->subDays($i)->format('Y-m-d');
            $row = $dailyData->get($date);
            $dayOfWeek = Carbon::parse($date)->dayOfWeek;

            $revenueByDay[] = [
                'day' => $dayNames[$dayOfWeek],
                'revenue' => (float)($row?->day_revenue ?? 0),
                'orders' => (int)($row?->orders_count ?? 0),
            ];
        }

        // Top products
        $topOrderItems = OrderItem::select('product_id', 'product_name')
            ->selectRaw('SUM(quantity) as units_sold, SUM(total) as revenue')
            ->groupBy('product_id', 'product_name')
            ->orderByDesc('revenue')
            ->limit(5)
            ->get();

        $topProducts = $topOrderItems->map(function ($item) {
            $product = Product::find($item->product_id);
            return [
                'productId' => $product?->public_id ?? "prod-{$item->product_id}",
                'name' => $item->product_name,
                'unitsSold' => (int)$item->units_sold,
                'revenue' => (float)$item->revenue,
            ];
        })->values();

        return ApiResponse::success([
            'totalRevenue' => $totalRevenue,
            'totalOrders' => $totalOrders,
            'totalProducts' => $totalProducts,
            'activeProducts' => $activeProducts,
            'activeCampaigns' => $activeCampaigns,
            'lowStockCount' => $lowStockCount,
            'pendingReviews' => $pendingReviews,
            'revenueByDay' => $revenueByDay,
            'topProducts' => $topProducts,
        ]);
    }
}

