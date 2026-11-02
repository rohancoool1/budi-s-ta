<?php

namespace Tests\Feature;

use App\Models\Barber;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\TestCase;

class ActivityChartTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.timezone' => 'Asia/Makassar', 'app.locale' => 'id']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_capster_chart_counts_service_quantity_for_only_this_capster_and_period(): void
    {
        $barber = Barber::firstOrFail();
        $other = Barber::where('id', '!=', $barber->id)->firstOrFail();
        $order = $this->service($barber, '2026-10-01 00:00:00', 2);
        $order->items()->create(['item_type' => 'product', 'barber_id' => $barber->id,
            'product_name' => 'Produk', 'quantity' => 90, 'unit_price' => 1000, 'line_total' => 90000]);
        $this->service($barber, '2026-10-31 23:59:59', 3);
        $this->service($barber, '2026-11-01 00:00:00', 100);
        $this->service($barber, '2026-10-10 10:00:00', 80, 'pending');
        $this->service($barber, '2026-10-10 10:00:00', 70, 'cancelled');
        $this->service($other, '2026-10-10 10:00:00', 60);

        $this->get($this->capsterUrl(['date' => '2026-10-19', 'period' => 'month']))
            ->assertOk()->assertSee('data-activity-chart="capster-services"', false)
            ->assertViewHas('serviceChart', fn ($chart) => $chart['total'] === 5
                && count($chart['points']) === 31 && $chart['points'][0]['value'] === 2
                && $chart['points'][1]['value'] === 0 && $chart['points'][30]['value'] === 3)
            ->assertViewHas('summary', fn ($summary) => $summary['completed'] === 5);
    }

    public function test_capster_chart_uses_booking_then_order_date_as_fallback(): void
    {
        $barber = Barber::firstOrFail();
        $service = Service::firstOrFail();
        $booking = Booking::create(['booking_type' => 'artist', 'artist_id' => $barber->slug,
            'barber_id' => $barber->id, 'service_id' => $service->slug, 'service_catalog_id' => $service->id,
            'appointment_date' => '2026-10-19', 'appointment_time' => '09:00', 'name' => 'Uji grafik',
            'phone' => '081234567890', 'starts_at' => '2026-10-19 09:00:00', 'ends_at' => '2026-10-19 09:45:00',
            'duration_minutes' => 45, 'status' => 'completed']);
        $order = $this->service($barber, null, 2);
        $order->forceFill(['booking_id' => $booking->id, 'created_at' => '2020-01-01 00:00:00'])->save();
        $order->items()->create(['item_type' => 'service', 'barber_id' => $barber->id,
            'product_name' => 'Layanan kedua', 'quantity' => 1, 'unit_price' => 1000, 'line_total' => 1000]);
        $this->service($barber, null, 4)->forceFill(['created_at' => '2026-10-19 23:59:59'])->save();

        $this->get($this->capsterUrl(['date' => '2026-10-19', 'period' => 'day']))->assertOk()
            ->assertViewHas('serviceChart', fn ($chart) => count($chart['points']) === 24
                && $chart['total'] === 7 && $chart['points'][9]['value'] === 3 && $chart['points'][23]['value'] === 4);
    }

    public function test_capster_chart_is_independent_of_pagination_and_sort(): void
    {
        for ($i = 0; $i < 16; $i++) {
            $this->service(Barber::firstOrFail(), '2026-10-19 10:00:00', 2);
        }
        $this->get($this->capsterUrl(['date' => '2026-10-19', 'period' => 'year',
            'sort' => 'quantity', 'direction' => 'asc', 'page' => 2]))->assertOk()
            ->assertViewHas('serviceChart', fn ($chart) => $chart['total'] === 32
                && count($chart['points']) === 12 && $chart['points'][9]['value'] === 32)
            ->assertViewHas('history', fn ($history) => $history->count() === 1);
    }

    public function test_all_time_capster_chart_uses_recorded_years_and_empty_chart_renders(): void
    {
        $this->get($this->capsterUrl())->assertOk()->assertSee('Belum ada data yang cocok dengan periode ini.')
            ->assertViewHas('serviceChart', fn ($chart) => $chart['points'] === [] && $chart['total'] === 0);
        $this->service(Barber::firstOrFail(), '2023-01-01 12:00:00', 2);
        $this->service(Barber::firstOrFail(), '2026-12-31 23:59:59', 3);
        $this->get($this->capsterUrl(['period' => 'month', 'date' => '']))->assertOk()
            ->assertViewHas('serviceChart', fn ($chart) => $chart['total'] === 5
                && array_column($chart['points'], 'label') === ['2023', '2026']);
    }

    public function test_dashboard_separates_order_counts_from_paid_deposit_and_balance(): void
    {
        $order = $this->order('2024-02-01 00:00:00');
        foreach ([2, 4] as $quantity) {
            $order->items()->create(['item_type' => 'service', 'product_name' => 'Layanan',
                'quantity' => $quantity, 'unit_price' => 1000, 'line_total' => 1000 * $quantity]);
        }
        $this->payment($order, 50000, '2024-02-01 12:00:00');
        $this->payment($order, 50000, '2024-02-29 23:59:59');
        $this->payment($order, 90000, '2024-02-10 12:00:00', 'pending');
        $this->payment($order, 80000, '2024-02-10 12:00:00', 'refunded');
        $this->payment($order, 70000, '2024-03-01 00:00:00');
        $this->payment($order, 60000, null);
        $this->order('2024-02-29 23:59:59');
        $this->order('2024-02-10 12:00:00', 'cancelled');
        $this->order('2024-01-31 23:59:59');
        $this->order('2024-03-01 00:00:00');

        $this->get(route('admin.dashboard', ['chart_date' => '2024-02-19', 'chart_period' => 'month']))
            ->assertOk()->assertSee('data-activity-chart="dashboard-transactions"', false)
            ->assertSee('data-activity-chart="dashboard-payments"', false)
            ->assertViewHas('activityCharts', fn ($charts) => $charts['transactions']['total'] === 2
                && count($charts['transactions']['points']) === 29
                && $charts['transactions']['points'][1]['value'] === 0
                && $charts['payments']['total'] === 100000
                && $charts['payments']['points'][0]['value'] === 50000
                && $charts['payments']['points'][28]['value'] === 50000);
    }

    public function test_dashboard_counts_receipts_on_paid_date_even_if_order_is_from_previous_period(): void
    {
        $order = $this->order('2025-12-31 23:59:59');
        $this->payment($order, 25000, '2026-01-01 00:00:00');
        $this->payment($order, 35000, '2026-12-31 23:59:59');
        $this->payment($order, 99000, '2027-01-01 00:00:00');
        $this->get(route('admin.dashboard', ['chart_date' => '2026-05-01', 'chart_period' => 'year']))
            ->assertOk()->assertViewHas('activityCharts', fn ($charts) => $charts['transactions']['total'] === 0
                && count($charts['payments']['points']) === 12 && $charts['payments']['total'] === 60000
                && $charts['payments']['points'][0]['value'] === 25000
                && $charts['payments']['points'][11]['value'] === 35000);
    }

    public function test_dashboard_day_has_24_hours_and_default_is_current_month(): void
    {
        $this->travelTo(Carbon::create(2026, 11, 2, 0, 5, 0, 'Asia/Makassar'));
        try {
            $this->order('2026-11-02 00:00:00');
            $this->order('2026-11-02 23:59:59');
            $this->order('2026-11-03 00:00:00');
            $this->get(route('admin.dashboard'))->assertOk()
                ->assertViewHas('chartFilters', ['date' => '2026-11-02', 'period' => 'month']);
            $this->get(route('admin.dashboard', ['chart_date' => '2026-11-02', 'chart_period' => 'day']))
                ->assertOk()->assertViewHas('activityCharts', fn ($charts) => count($charts['transactions']['points']) === 24
                    && $charts['transactions']['total'] === 2 && $charts['transactions']['points'][0]['value'] === 1
                    && $charts['transactions']['points'][23]['value'] === 1);
        } finally {
            $this->travelBack();
        }
    }

    public function test_invalid_dashboard_filters_are_rejected(): void
    {
        foreach ([['chart_date' => '2026-02-29'], ['chart_date' => '9999-01-01'],
            ['chart_date' => ['2026-01-01']], ['chart_period' => 'week'], ['chart_period' => ['month']]] as $query) {
            $this->getJson(route('admin.dashboard', $query))->assertUnprocessable()
                ->assertJsonValidationErrors(array_key_first($query));
        }
    }

    public function test_guests_and_non_admin_accounts_cannot_access_admin_charts(): void
    {
        auth()->logout();
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
        $this->get($this->capsterUrl())->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get($this->capsterUrl())->assertForbidden();
    }

    private function capsterUrl(array $query = []): string
    {
        return route('admin.capsters.show', ['barber' => Barber::firstOrFail(), ...$query]);
    }

    private function order(string $created, string $status = 'completed'): Order
    {
        $order = Order::create(['customer_name' => 'Uji grafik', 'phone' => '081234567890',
            'payment_method' => 'cash', 'payment_status' => 'paid', 'channel' => 'cashier',
            'transaction_type' => 'service', 'status' => $status, 'subtotal' => 100000, 'total' => 100000]);
        $order->forceFill(['created_at' => $created])->save();
        return $order;
    }

    private function service(Barber $barber, ?string $date, int $quantity, string $status = 'completed'): Order
    {
        $order = $this->order('2026-01-01 00:00:00', $status);
        $order->update(['service_starts_at' => $date]);
        $order->items()->create(['item_type' => 'service', 'barber_id' => $barber->id,
            'product_name' => 'Layanan uji grafik', 'quantity' => $quantity,
            'unit_price' => 10000, 'line_total' => $quantity * 10000]);
        return $order;
    }

    private function payment(Order $order, int $amount, ?string $paidAt, string $status = 'paid'): void
    {
        $order->payments()->create(['reference' => (string) Str::uuid(), 'method' => 'cash',
            'provider' => 'manual', 'amount' => $amount, 'status' => $status, 'paid_at' => $paidAt]);
    }
}
