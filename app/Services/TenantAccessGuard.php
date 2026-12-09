<?php

namespace App\Services;

use App\Models\Client;
use Carbon\Carbon;

class TenantAccessGuard
{
    public static function isLocked(?Client $client): bool
    {
        if (! $client) {
            return false;
        }

        if (in_array($client->status, ['suspended', 'nonaktif', 'kadaluarsa'], true)) {
            return true;
        }

        $subscription = $client->latestSubscription;
        if (! $subscription) {
            return false;
        }

        if (in_array($subscription->status, ['suspended', 'kadaluarsa', 'nonaktif', 'ditolak'], true)) {
            return true;
        }

        return $subscription->end_date && Carbon::parse($subscription->end_date)->isPast();
    }
}
