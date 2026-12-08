<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;

class NoShowPolicy
{
    public const MIN_GRACE_MINUTES = 5;

    public const MAX_GRACE_MINUTES = 1440;

    public static function graceMinutes(): int
    {
        $fallback = 30;

        if (! Schema::hasTable('site_settings')) {
            return $fallback;
        }

        $value = SiteSetting::query()->where('key', 'no_show_grace_minutes')->value('value');
        $minutes = filter_var($value, FILTER_VALIDATE_INT);

        return $minutes === false
            ? $fallback
            : max(self::MIN_GRACE_MINUTES, min(self::MAX_GRACE_MINUTES, $minutes));
    }

    public static function isOverdue(Booking $booking): bool
    {
        return in_array($booking->status, ['deposit', 'confirmed'], true)
            && $booking->starts_at !== null
            && $booking->starts_at->lte(now()->subMinutes(self::graceMinutes()));
    }
}
