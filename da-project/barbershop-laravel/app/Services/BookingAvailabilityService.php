<?php

namespace App\Services;

use App\Models\Barber;
use App\Models\Booking;
use App\Models\Order;
use App\Models\Service;
use App\Support\ServiceSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class BookingAvailabilityService
{
    /**
     * Return each minute in the store's operating window with the reason it cannot be booked.
     * @return array<int, array{time: string, available: bool, reason: ?string, barber: ?string, ends_at: ?string}>
     */
    public function minuteAvailability(string $serviceSlug, string $date, ?string $barberSlug = null): array
    {
        $service = Service::query()->where('slug', $serviceSlug)->where('is_active', true)->first();

        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'Layanan tidak tersedia.']);
        }

        $settings = ServiceSchedule::settings();
        $duration = ServiceSchedule::durationMinutes($settings);
        $opening = ServiceSchedule::openingTime($settings);
        $closing = ServiceSchedule::closingTime($settings);
        $openAt = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$opening, config('app.timezone'));
        $closeAt = CarbonImmutable::createFromFormat('Y-m-d H:i', $date.' '.$closing, config('app.timezone'));
        $barbers = Barber::query()
            ->where('is_active', true)
            ->when($barberSlug, fn ($query) => $query->where('slug', $barberSlug))
            ->orderBy('sort_order')
            ->get();

        $orders = Order::query()
            ->with(['items' => fn ($query) => $query->where('item_type', 'service')->with('barber')])
            ->whereIn('transaction_type', ['service', 'mixed'])
            ->where('status', '!=', 'cancelled')
            ->where(fn ($query) => $query->whereNull('booking_id')->orWhereIn('payment_status', ['partial', 'paid']))
            ->whereDate('service_starts_at', $date)
            ->whereNotNull('service_ends_at')
            ->whereHas('items', fn ($query) => $query->where('item_type', 'service')
                ->when($barberSlug, fn ($query) => $query->whereHas('barber', fn ($barberQuery) => $barberQuery->where('slug', $barberSlug))))
            ->orderBy('service_starts_at')
            ->get();

        $busyByBarber = [];
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ($item->item_type !== 'service' || ! $item->barber_id || ! $order->service_starts_at || ! $order->service_ends_at) {
                    continue;
                }

                $busyByBarber[$item->barber_id][] = [
                    'barber' => $item->barber?->name ?? 'Capster',
                    'starts_at' => $order->service_starts_at,
                    'ends_at' => $order->service_ends_at,
                ];
            }
        }

        $now = CarbonImmutable::now(config('app.timezone'));
        $slots = [];

        for ($startsAt = $openAt; $startsAt->lte($closeAt); $startsAt = $startsAt->addMinute()) {
            $endsAt = $startsAt->addMinutes($duration);
            $time = $startsAt->format('H:i');
            $reason = null;
            $assignedBarber = null;

            if ($startsAt->lte($now)) {
                $reason = 'Waktu ini sudah lewat. Silakan pilih waktu yang akan datang.';
            } elseif ($endsAt->gt($closeAt)) {
                $reason = "Layanan berdurasi {$duration} menit dan tidak akan selesai sebelum toko tutup pukul {$closing}.";
            } elseif ($barbers->isEmpty()) {
                $reason = $barberSlug ? 'Capster ini sedang tidak tersedia.' : 'Belum ada capster aktif untuk menerima booking.';
            } else {
                $onShift = [];
                $conflicts = [];

                foreach ($barbers as $barber) {
                    $shiftStart = $this->timeOnDate($startsAt, $barber->work_start_time ?: $opening);
                    $shiftEnd = $this->timeOnDate($startsAt, $barber->work_end_time ?: $closing);
                    if ($startsAt->lt($shiftStart) || $endsAt->gt($shiftEnd)) {
                        continue;
                    }

                    $onShift[] = $barber;
                    $barberConflicts = collect($busyByBarber[$barber->id] ?? [])
                        ->filter(fn (array $busy) => $busy['starts_at']->lt($endsAt) && $busy['ends_at']->gt($startsAt));

                    if ($barberConflicts->isEmpty()) {
                        $assignedBarber = $barber;
                        break;
                    }

                    foreach ($barberConflicts as $busy) {
                        $conflicts[$barber->id.'-'.$busy['starts_at']->timestamp] = $busy;
                    }
                }

                if (! $assignedBarber) {
                    if ($onShift === []) {
                        $reason = $barberSlug
                            ? 'Capster ini tidak bertugas pada waktu tersebut atau layanan melewati jam kerjanya.'
                            : 'Tidak ada capster yang bertugas sampai layanan selesai pada waktu ini.';
                    } else {
                        $details = collect($conflicts)->map(fn (array $busy) => $busy['barber'].' pukul '.$busy['starts_at']->format('H:i').'–'.$busy['ends_at']->format('H:i'))->implode('; ');
                        $reason = $barberSlug
                            ? 'Jadwal capster ini bertabrakan dengan layanan pada pukul '.collect($conflicts)->map(fn (array $busy) => $busy['starts_at']->format('H:i').'–'.$busy['ends_at']->format('H:i'))->unique()->implode(', ').'.'
                            : 'Semua capster sedang melayani: '.$details.'.';
                    }
                }
            }

            $slots[] = [
                'time' => $time,
                'available' => $reason === null,
                'reason' => $reason,
                'barber' => $assignedBarber?->name,
                'ends_at' => $reason === null ? $endsAt->format('H:i') : null,
            ];
        }

        return $slots;
    }

    /**
     * @return array{barber: Barber, service: Service, starts_at: CarbonImmutable, ends_at: CarbonImmutable, duration_minutes: int}
     */
    public function resolve(
        string $serviceSlug,
        string $date,
        string $time,
        ?string $barberSlug = null,
        ?int $ignoreBookingId = null,
        bool $lock = false,
    ): array {
        $service = Service::query()->where('slug', $serviceSlug)->where('is_active', true)->first();

        if (! $service) {
            throw ValidationException::withMessages(['service_id' => 'Layanan tidak tersedia.']);
        }

        $startsAt = CarbonImmutable::createFromFormat(
            'Y-m-d H:i',
            $date.' '.$time,
            config('app.timezone'),
        );
        $scheduleSettings = ServiceSchedule::settings();
        $durationMinutes = ServiceSchedule::durationMinutes($scheduleSettings);
        $endsAt = $startsAt->addMinutes($durationMinutes);
        $shopOpen = $this->timeOnDate($startsAt, ServiceSchedule::openingTime($scheduleSettings));
        $lastStart = $this->timeOnDate($startsAt, ServiceSchedule::latestStartTime($scheduleSettings));
        $shopClose = $this->timeOnDate($startsAt, ServiceSchedule::closingTime($scheduleSettings));

        if ($startsAt->lt($shopOpen) || $startsAt->gt($lastStart)) {
            throw ValidationException::withMessages([
                'appointment_time' => 'Booking hanya tersedia pukul '.$shopOpen->format('H:i').'–'.$lastStart->format('H:i').'.',
            ]);
        }

        if ($endsAt->gt($shopClose)) {
            $latestStart = $shopClose->subMinutes($durationMinutes);

            throw ValidationException::withMessages([
                'appointment_time' => "Layanan {$service->name} berdurasi {$durationMinutes} menit. Waktu mulai paling akhir adalah {$latestStart->format('H:i')} agar selesai sebelum toko tutup.",
            ]);
        }

        $barbers = Barber::query()
            ->where('is_active', true)
            ->when($barberSlug, fn ($query) => $query->where('slug', $barberSlug))
            ->orderBy('sort_order')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();

        if ($barbers->isEmpty()) {
            throw ValidationException::withMessages([
                'artist_id' => $barberSlug
                    ? 'Capster yang dipilih sedang tidak tersedia.'
                    : 'Belum ada capster aktif yang dapat menerima booking.',
            ]);
        }

        $hasBarberOnShift = false;

        foreach ($barbers as $barber) {
            $barberStarts = $this->timeOnDate($startsAt, $barber->work_start_time ?: ServiceSchedule::openingTime($scheduleSettings));
            $barberEnds = $this->timeOnDate($startsAt, $barber->work_end_time ?: ServiceSchedule::closingTime($scheduleSettings));

            if ($startsAt->lt($barberStarts) || $endsAt->gt($barberEnds)) {
                continue;
            }

            $hasBarberOnShift = true;

            if (! $this->hasConflict($barber, $startsAt, $endsAt, $ignoreBookingId, $lock)) {
                return [
                    'barber' => $barber,
                    'service' => $service,
                    'starts_at' => $startsAt,
                    'ends_at' => $endsAt,
                    'duration_minutes' => $durationMinutes,
                ];
            }
        }

        if (! $hasBarberOnShift) {
            throw ValidationException::withMessages([
                'appointment_time' => $barberSlug
                    ? 'Waktu tersebut berada di luar jam kerja capster yang dipilih.'
                    : 'Tidak ada capster yang bertugas sampai layanan selesai pada waktu tersebut.',
            ]);
        }

        throw ValidationException::withMessages([
            'appointment_time' => $barberSlug
                ? 'Slot ini sudah digunakan booking atau walk-in untuk capster tersebut. Silakan pilih waktu lain.'
                : 'Semua capster sudah terisi pada waktu tersebut. Silakan pilih waktu lain.',
        ]);
    }

    private function timeOnDate(CarbonImmutable $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat(
            'Y-m-d H:i',
            $date->toDateString().' '.substr($time, 0, 5),
            config('app.timezone'),
        );
    }

    public function applyToBooking(Booking $booking, array $slot): Booking
    {
        /** @var Barber $barber */
        $barber = $slot['barber'];
        /** @var Service $service */
        $service = $slot['service'];

        $booking->fill([
            'artist_id' => $barber->slug,
            'barber_id' => $barber->id,
            'service_id' => $service->slug,
            'service_catalog_id' => $service->id,
            'appointment_date' => $slot['starts_at']->toDateString(),
            'appointment_time' => $slot['starts_at']->format('H:i'),
            'starts_at' => $slot['starts_at'],
            'ends_at' => $slot['ends_at'],
            'duration_minutes' => $slot['duration_minutes'],
        ]);

        return $booking;
    }

    private function hasConflict(
        Barber $barber,
        CarbonImmutable $startsAt,
        CarbonImmutable $endsAt,
        ?int $ignoreBookingId,
        bool $lock,
    ): bool {
        $query = Order::query()
            ->whereIn('transaction_type', ['service', 'mixed'])
            ->where('status', '!=', 'cancelled')
            ->where(function ($query): void {
                $query->whereNull('booking_id')
                    ->orWhereIn('payment_status', ['partial', 'paid']);
            })
            ->whereNotNull('service_starts_at')
            ->where('service_starts_at', '<', $endsAt)
            // Interval yang bersebelahan tidak bertabrakan: layanan
            // 09.00–09.45 membuat waktu 09.45 langsung tersedia.
            ->where('service_ends_at', '>', $startsAt)
            ->when($ignoreBookingId, fn ($query) => $query->where(function ($query) use ($ignoreBookingId): void {
                $query->whereNull('booking_id')->orWhere('booking_id', '!=', $ignoreBookingId);
            }))
            ->whereHas('items', fn ($query) => $query
                ->where('item_type', 'service')
                ->where('barber_id', $barber->id));

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() !== null;
    }

    /**
     * @return array<int, array{barber: string, starts_at: string, ends_at: string}>
     */
    public function unavailableSlots(string $date, ?string $barberSlug = null): array
    {
        return Order::query()
            ->with(['items' => fn ($query) => $query->where('item_type', 'service')->with('barber')])
            ->whereIn('transaction_type', ['service', 'mixed'])
            ->where('status', '!=', 'cancelled')
            ->where(function ($query): void {
                $query->whereNull('booking_id')
                    ->orWhereIn('payment_status', ['partial', 'paid']);
            })
            ->whereDate('service_starts_at', $date)
            ->whereNotNull('service_ends_at')
            ->whereHas('items', fn ($query) => $query
                ->where('item_type', 'service')
                ->when($barberSlug, fn ($query) => $query->whereHas('barber', fn ($barberQuery) => $barberQuery->where('slug', $barberSlug))))
            ->orderBy('service_starts_at')
            ->get()
            ->map(function (Order $order): ?array {
                $item = $order->items->first();

                if (! $item || ! $order->service_starts_at || ! $order->service_ends_at) {
                    return null;
                }

                return [
                    'barber' => $item->barber?->name ?? 'Capster',
                    'starts_at' => $order->service_starts_at->format('H:i'),
                    'ends_at' => $order->service_ends_at->format('H:i'),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
