<?php

namespace Tests\Feature;

use App\Models\Barber;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CapsterDatePeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.timezone' => 'Asia/Makassar']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    public function test_bb35_ui_has_one_date_input_and_one_period_select(): void
    {
        $html = $this->get($this->url())->assertOk()->getContent();
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $this->assertSame(1, $xpath->query('//form[@id="capster-filters"]//input[@type="date"]')->length);
        $this->assertSame(1, $xpath->query('//form[@id="capster-filters"]//select[@name="period"]')->length);
        $this->assertSame(0, $xpath->query('//form[@id="capster-filters"]//*[@name="month" or @name="year"]')->length);
        $this->assertSame(3, $xpath->query('//select[@name="period"]/option')->length);
    }

    public static function periods(): array
    {
        return [
            'day leap day' => ['day', '2024-02-29', '2024-02-29 00:00:00', '2024-02-29 23:59:59', '2024-03-01 00:00:00'],
            'month derives first day' => ['month', '2024-02-29', '2024-02-01 00:00:00', '2024-02-29 23:59:59', '2024-03-01 00:00:00'],
            'year derives january' => ['year', '2024-09-18', '2024-01-01 00:00:00', '2024-12-31 23:59:59', '2025-01-01 00:00:00'],
            'december rollover' => ['month', '2026-12-31', '2026-12-01 00:00:00', '2026-12-31 23:59:59', '2027-01-01 00:00:00'],
        ];
    }

    #[DataProvider('periods')]
    public function test_bb35_bb36_period_uses_inclusive_start_and_exclusive_end(string $period, string $date, string $first, string $last, string $outside): void
    {
        foreach ([$first, $last, $outside, date('Y-m-d H:i:s', strtotime($first) - 1)] as $time) {
            $this->order($time);
        }
        $this->get($this->url(['date' => $date, 'period' => $period]))->assertOk()
            ->assertViewHas('history', fn ($h) => $h->total() === 2)
            ->assertViewHas('summary', fn ($s) => $s['completed'] === 2 && $s['transactions'] === 2);
    }

    public static function invalidInputs(): array
    {
        return [[['date' => '2026-02-29'], 'date'], [['date' => '2026-13-01'], 'date'],
            [['date' => '1899-12-31'], 'date'], [['date' => '9999-01-01'], 'date'],
            [['date' => ['2026-10-19']], 'date'], [['period' => 'today'], 'period'],
            [['period' => 'all'], 'period'], [['period' => ['day']], 'period']];
    }

    #[DataProvider('invalidInputs')]
    public function test_bb37_invalid_date_or_period_is_rejected(array $query, string $field): void
    {
        $this->getJson($this->url($query))->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    public function test_bb37_empty_date_means_all_time_even_when_period_is_selected(): void
    {
        $this->order('2023-01-01 12:00:00');
        $this->order('2026-10-19 12:00:00');
        foreach (['day', 'month', 'year'] as $period) {
            $this->get($this->url(['date' => '', 'period' => $period]))->assertOk()
                ->assertViewHas('history', fn ($h) => $h->total() === 2)
                ->assertViewHas('periodLabel', 'Semua waktu');
        }
    }

    public function test_bb34_booking_is_not_counted_twice_and_its_date_is_used_when_order_schedule_is_missing(): void
    {
        $barber = Barber::firstOrFail();
        $service = Service::firstOrFail();
        $booking = Booking::create(['booking_type' => 'artist', 'artist_id' => $barber->slug,
            'barber_id' => $barber->id, 'service_id' => $service->slug, 'service_catalog_id' => $service->id,
            'appointment_date' => '2026-10-19', 'appointment_time' => '10:00', 'name' => 'Uji booking',
            'phone' => '081234567890', 'starts_at' => '2026-10-19 10:00:00', 'ends_at' => '2026-10-19 10:45:00',
            'duration_minutes' => 45, 'status' => 'completed']);
        $order = $this->order(null, ['booking_id' => $booking->id, 'channel' => 'booking']);
        $order->forceFill(['created_at' => '2025-01-01 00:00:00'])->save();
        $order->items()->create(['item_type' => 'service', 'barber_id' => $barber->id,
            'product_name' => 'Layanan kedua', 'quantity' => 2, 'unit_price' => 10000, 'line_total' => 20000]);
        $this->get($this->url(['date' => '2026-10-19', 'period' => 'day']))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['completed'] === 3 && $s['transactions'] === 1)
            ->assertViewHas('history', fn ($h) => $h->total() === 2);
    }

    public function test_bb38_sort_links_reset_page_keep_period_and_pagination_keeps_sort(): void
    {
        for ($i = 0; $i < 16; $i++) {
            $this->order('2026-10-19 10:00:00');
        }
        $response = $this->get($this->url(['date' => '2026-10-19', 'period' => 'month',
            'sort' => 'quantity', 'direction' => 'asc', 'page' => 2]))->assertOk()
            ->assertViewHas('summary', fn ($s) => $s['completed'] === 16);
        $dom = new \DOMDocument;
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//thead//a') as $a) {
            parse_str(parse_url($a->getAttribute('href'), PHP_URL_QUERY), $query);
            $this->assertArrayNotHasKey('page', $query);
            $this->assertSame('2026-10-19', $query['date']);
            $this->assertSame('month', $query['period']);
            if ($query['sort'] === 'quantity') {
                $this->assertSame('desc', $query['direction']);
            }
        }
        parse_str(parse_url($response['history']->url(1), PHP_URL_QUERY), $pagination);
        $this->assertSame('quantity', $pagination['sort']);
        $this->assertSame('asc', $pagination['direction']);
        $this->assertSame('2026-10-19', $pagination['date']);
    }

    private function url(array $query = []): string
    {
        return route('admin.capsters.show', ['barber' => Barber::firstOrFail(), ...$query]);
    }

    private function order(?string $start, array $extra = []): Order
    {
        $order = Order::create(['customer_name' => 'Uji periode', 'phone' => '081234567890',
            'payment_method' => 'cash', 'payment_status' => 'paid', 'channel' => 'cashier',
            'transaction_type' => 'service', 'status' => 'completed', 'subtotal' => 10000,
            'total' => 10000, 'service_starts_at' => $start, ...$extra]);
        $order->items()->create(['item_type' => 'service', 'barber_id' => Barber::firstOrFail()->id,
            'product_name' => 'Layanan periode', 'unit_price' => 10000, 'quantity' => 1, 'line_total' => 10000]);
        return $order;
    }
}
