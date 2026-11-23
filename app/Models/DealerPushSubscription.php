<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DealerPushSubscription extends Model
{
    public $timestamps = false;

    protected $hidden = ['subscription'];

    protected $casts = ['subscription' => 'encrypted:array', 'topics' => 'array'];

    public static function acceptsEndpoint(string $endpoint): bool
    {
        $url = parse_url($endpoint);

        return ($url['scheme'] ?? null) === 'https'
            && ! isset($url['user']) && ! isset($url['pass']) && ! isset($url['fragment'])
            && ($url['port'] ?? 443) === 443
            && in_array(strtolower($url['host'] ?? ''), [
                'fcm.googleapis.com', 'updates.push.services.mozilla.com',
                'web.push.apple.com', 'wns2-bn3p.notify.windows.com',
            ], true)
            && filled($url['path'] ?? null);
    }
}
