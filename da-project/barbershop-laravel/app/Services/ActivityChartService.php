<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ActivityChartService
{
    // Same date precedence as the capster history and summary.
    public const SERVICE_DATE = 'COALESCE(orders.service_starts_at, bookings.starts_at, orders.created_at)';

    public function capster(Builder $completedServices, ?Carbon $start, ?Carbon $end, string $period): array
    {
        $bucket = $start ? $this->bucketFor($period) : 'year';
        $totals = $this->totals($completedServices, self::SERVICE_DATE, 'SUM(order_items.quantity)', $bucket);

        return $this->series($totals, $start, $end, $bucket, 'layanan');
    }

    public function dashboard(string $date, string $period): array
    {
        $start = Carbon::createFromFormat('!Y-m-d', $date, config('app.timezone'));
        $start = match ($period) {
            'year' => $start->startOfYear(),
            'month' => $start->startOfMonth(),
            default => $start->startOfDay(),
        };
        $end = match ($period) {
            'year' => $start->copy()->addYear(),
            'month' => $start->copy()->addMonth(),
            default => $start->copy()->addDay(),
        };
        $bucket = $this->bucketFor($period);

        // One order = one transaction, irrespective of its items or instalments.
        $orders = Order::query()
            ->where('status', '!=', 'cancelled')
            ->whereDoesntHave('booking', fn ($query) => $query->where('status', 'cancelled'))
            ->where('created_at', '>=', $start->toDateTimeString())
            ->where('created_at', '<', $end->toDateTimeString());

        // Actual receipts, including deposit and balance on their own paid dates.
        // This matches the existing dashboard income cards; it is not net profit.
        $payments = Payment::query()->where('status', 'paid')
            ->where('paid_at', '>=', $start->toDateTimeString())
            ->where('paid_at', '<', $end->toDateTimeString());

        return [
            'label' => match ($period) {
                'year' => 'Tahun '.$start->format('Y'),
                'month' => $start->translatedFormat('F Y'),
                default => $start->format('d/m/Y'),
            },
            'transactions' => $this->series($this->totals($orders, 'orders.created_at', 'COUNT(*)', $bucket), $start, $end, $bucket, 'transaksi'),
            'payments' => $this->series($this->totals($payments, 'payments.paid_at', 'SUM(payments.amount)', $bucket), $start, $end, $bucket, 'rupiah'),
        ];
    }

    private function bucketFor(string $period): string
    {
        return match ($period) {
            'year' => 'month',
            'month' => 'day',
            default => 'hour',
        };
    }

    private function totals(Builder $query, string $column, string $aggregate, string $bucket): array
    {
        // All expressions are internal constants. Request values never become SQL.
        $format = match ($bucket) {
            'year' => '%Y',
            'month' => '%Y-%m-01',
            'day' => '%Y-%m-%d',
            default => '%Y-%m-%d %H:00',
        };
        $expression = $query->getModel()->getConnection()->getDriverName() === 'sqlite'
            ? "strftime('$format', $column)"
            : "DATE_FORMAT($column, '$format')";

        return (clone $query)->reorder()
            ->selectRaw("$expression AS chart_bucket, $aggregate AS chart_total")
            ->groupByRaw($expression)->orderBy('chart_bucket')->get()
            ->mapWithKeys(fn ($row) => [(string) $row->chart_bucket => (int) $row->chart_total])
            ->all();
    }

    private function series(array $totals, ?Carbon $start, ?Carbon $end, string $bucket, string $unit): array
    {
        $points = [];
        if ($start && $end) {
            for ($cursor = $start->copy(); $cursor->lt($end);) {
                $key = match ($bucket) {
                    'month' => $cursor->format('Y-m-01'),
                    'day' => $cursor->format('Y-m-d'),
                    default => $cursor->format('Y-m-d H:00'),
                };
                $points[] = [
                    'label' => match ($bucket) {
                        'month' => $cursor->translatedFormat('M'),
                        'day' => $cursor->format('d'),
                        default => $cursor->format('H:i'),
                    },
                    'full_label' => match ($bucket) {
                        'month' => $cursor->translatedFormat('F Y'),
                        'day' => $cursor->format('d/m/Y'),
                        default => $cursor->format('d/m/Y H:i'),
                    },
                    'value' => $totals[$key] ?? 0,
                ];
                match ($bucket) {
                    'month' => $cursor->addMonth(),
                    'day' => $cursor->addDay(),
                    default => $cursor->addHour(),
                };
            }
        } else {
            // All-time capster view: one bar per recorded year, never a daily
            // loop across an unbounded history or a query limited by pagination.
            foreach ($totals as $year => $value) {
                $points[] = ['label' => (string) $year, 'full_label' => 'Tahun '.$year, 'value' => $value];
            }
        }

        return [
            'points' => $points,
            'total' => array_sum(array_column($points, 'value')),
            'unit' => $unit,
            'interval' => match ($bucket) {
                'year' => 'Per tahun yang memiliki data',
                'month' => 'Per bulan',
                'day' => 'Per tanggal',
                default => 'Per jam',
            },
        ];
    }
}
