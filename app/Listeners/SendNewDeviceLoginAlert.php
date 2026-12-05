<?php

namespace App\Listeners;

use App\Mail\Auth\NewDeviceLoginAlert;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendNewDeviceLoginAlert implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public int $backoff = 60;

    /**
     * Handle the event.
     */
    public function handle(Login $event): void
    {
        $user = $event->user;

        if (! $user) {
            return;
        }

        $ip = request()->ip() ?? '127.0.0.1';
        $userAgent = request()->userAgent() ?? 'Unknown Browser';
        $deviceFingerprint = hash('sha256', $ip.'|'.$userAgent);

        $cacheKey = "user_known_devices:{$user->id}";
        $knownDevices = Cache::get($cacheKey, []);

        if (! in_array($deviceFingerprint, $knownDevices)) {
            // If the user already had known devices, this is a truly new device/IP
            if (! empty($knownDevices)) {
                Log::info("[Security] New device login detected for user {$user->id} from IP {$ip}");
                Mail::to($user)->queue(new NewDeviceLoginAlert(
                    user: $user,
                    ipAddress: $ip,
                    userAgent: $userAgent
                ));
            }

            // Record this device as known
            $knownDevices[] = $deviceFingerprint;
            Cache::put($cacheKey, $knownDevices, now()->addYear());
        }
    }
}
