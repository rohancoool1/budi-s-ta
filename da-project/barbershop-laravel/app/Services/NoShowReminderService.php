<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Order;
use App\Support\NoShowPolicy;
use Illuminate\Support\Facades\DB;

class NoShowReminderService
{
    public function __construct(private readonly AdminNotifier $notifier) {}

    public function notifyOverdueBookings(int $limit = 200): int
    {
        $cutoff = now()->subMinutes(NoShowPolicy::graceMinutes());
        $notified = 0;

        Booking::query()
            ->whereIn('status', ['deposit', 'confirmed'])
            ->whereNotNull('starts_at')
            ->where('starts_at', '<=', $cutoff)
            ->whereNull('no_show_notified_at')
            ->whereHas('orders', fn ($query) => $query
                ->whereIn('payment_status', ['partial', 'paid'])
                ->where('status', '!=', 'cancelled'))
            ->orderBy('id')
            ->limit($limit)
            ->get()
            ->each(function (Booking $candidate) use (&$notified, $cutoff): void {
                $booking = DB::transaction(function () use ($candidate, $cutoff): ?Booking {
                    $booking = Booking::query()->whereKey($candidate->id)->lockForUpdate()->first();

                    if (! $booking
                        || ! in_array($booking->status, ['deposit', 'confirmed'], true)
                        || $booking->starts_at?->gt($cutoff)
                        || $booking->no_show_notified_at !== null) {
                        return null;
                    }

                    $hasActivePaidOrder = Order::query()
                        ->where('booking_id', $booking->id)
                        ->whereIn('payment_status', ['partial', 'paid'])
                        ->where('status', '!=', 'cancelled')
                        ->exists();

                    if (! $hasActivePaidOrder) {
                        return null;
                    }

                    $booking->update(['no_show_notified_at' => now()]);

                    return $booking->refresh();
                }, 3);

                if (! $booking) {
                    return;
                }

                $this->notifier->send(
                    'booking_no_show_reminder',
                    'Periksa booking yang terlambat',
                    "Booking {$booking->name} pada {$booking->starts_at?->translatedFormat('d M Y, H:i')} sudah melewati batas toleransi. Tindak lanjuti status booking: tandai selesai jika layanan sudah dilakukan; jika pelanggan tidak datang, hubungi pelanggan lalu batalkan booking. Untuk booking yang sudah DP atau lunas, refund terlebih dahulu.",
                    route('admin.resources.edit', ['resource' => 'bookings', 'record' => $booking]),
                );
                $notified++;
            });

        return $notified;
    }
}
