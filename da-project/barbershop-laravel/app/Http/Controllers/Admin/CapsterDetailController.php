<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Barber;
use App\Models\OrderItem;
use App\Services\ActivityChartService;
use Illuminate\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class CapsterDetailController extends Controller
{
    public function __invoke(Request $request, Barber $barber, ActivityChartService $charts): View
    {
        $filters = $request->validate([
            'period' => ['nullable', Rule::in(['day', 'month', 'year'])],
            'date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:9998-12-31'],
        ]);
        $period = $filters['period'] ?? 'day';
        $filters = ['date' => $filters['date'] ?? '', 'period' => $period];
        $selectedDate = $filters['date'] !== ''
            ? Carbon::createFromFormat('!Y-m-d', $filters['date'], config('app.timezone')) : null;
        $start = $selectedDate ? match ($period) {
            'month' => $selectedDate->copy()->startOfMonth(),
            'year' => $selectedDate->copy()->startOfYear(),
            default => $selectedDate->copy(),
        } : null;
        $end = $start ? match ($period) {
            'month' => $start->copy()->addMonth(),
            'year' => $start->copy()->addYear(),
            default => $start->copy()->addDay(),
        } : null;
        $periodLabel = ! $start ? 'Semua waktu' : match ($period) {
            'month' => $start->translatedFormat('F Y'),
            'year' => 'Tahun '.$start->format('Y'),
            default => 'Tanggal '.$start->format('d/m/Y'),
        };
        // Booking and walk-in services share order_items; count each service only once.
        $services = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->leftJoin('bookings', 'bookings.id', '=', 'orders.booking_id')
            ->where('order_items.barber_id', $barber->id)
            ->where('order_items.item_type', 'service');

        $dateColumn = ActivityChartService::SERVICE_DATE;
        if ($start) {
            $services->whereRaw($dateColumn.' >= ? AND '.$dateColumn.' < ?', [
                $start->toDateTimeString(), $end->toDateTimeString(),
            ]);
        }
        $completed = (clone $services)->where('orders.status', 'completed');
        $serviceChart = $charts->capster($completed, $start, $end, $period);
        $summary = [
            'completed' => (int) (clone $completed)->sum('order_items.quantity'),
            'pending' => (int) (clone $services)->where('orders.status', 'pending')->sum('order_items.quantity'),
            'cancelled' => (int) (clone $services)->where('orders.status', 'cancelled')->sum('order_items.quantity'),
            'transactions' => (clone $completed)->distinct()->count('orders.id'),
        ];
        $serviceTotals = (clone $completed)
            ->select('order_items.product_name')
            ->selectRaw('SUM(order_items.quantity) as completed_quantity')
            ->groupBy('order_items.product_name')
            ->orderByDesc('completed_quantity')->orderBy('order_items.product_name')->get();
        // Only these fixed SQL expressions may be used for sorting.
        $sortColumns = [
            'date' => $dateColumn,
            'customer' => 'orders.customer_name',
            'service' => 'order_items.product_name',
            'quantity' => 'order_items.quantity',
            'source' => "CASE WHEN orders.booking_id IS NOT NULL OR orders.channel = 'booking' THEN 'Booking' WHEN orders.channel = 'cashier' THEN 'Walk-in / Kasir' ELSE 'Aplikasi' END",
            'status' => "CASE orders.status WHEN 'completed' THEN 'Selesai' WHEN 'pending' THEN 'Belum selesai' WHEN 'cancelled' THEN 'Dibatalkan' ELSE orders.status END",
            'payment' => "CASE orders.payment_status WHEN 'paid' THEN 'Lunas' WHEN 'partial' THEN 'DP' WHEN 'unpaid' THEN 'Belum dibayar' WHEN 'refunded' THEN 'Dikembalikan' ELSE orders.payment_status END",
            'transaction' => 'orders.id',
        ];
        $requestedSort = $request->string('sort')->toString();
        $sort = array_key_exists($requestedSort, $sortColumns) ? $requestedSort : 'date';
        $requestedDirection = $request->string('direction')->toString();
        $direction = in_array($requestedDirection, ['asc', 'desc'], true)
            ? $requestedDirection : ($sort === 'date' ? 'desc' : 'asc');
        $history = (clone $services)->select('order_items.*')->with('order.booking')
            ->orderByRaw($sortColumns[$sort].' '.$direction)
            ->orderBy('order_items.id', $direction)->paginate(15)
            ->appends([...$filters, 'sort' => $sort, 'direction' => $direction]);

        return view('admin.capsters.show', compact('barber', 'summary', 'serviceTotals', 'history', 'filters', 'periodLabel', 'sort', 'direction', 'serviceChart'));
    }
}
