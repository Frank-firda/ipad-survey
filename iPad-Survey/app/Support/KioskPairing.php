<?php

namespace App\Support;

use App\Models\IpadInstance;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

class KioskPairing
{
    public static function remember(int $instanceId): void
    {
        Cookie::queue(self::make($instanceId));
    }

    public static function forget(): void
    {
        Cookie::queue(self::forgetCookie());
    }

    public static function restore(Request $request): void
    {
        $sessionId = $request->session()->get('kiosk_instance_id');

        if ($sessionId && ! self::activeInstanceId($sessionId)) {
            $request->session()->forget('kiosk_instance_id');
            $sessionId = null;
        }

        if ($sessionId) {
            return;
        }

        $cookieId = self::instanceIdFromCookie($request);

        if (! $cookieId) {
            return;
        }

        if (! self::activeInstanceId($cookieId)) {
            self::forget();

            return;
        }

        $request->session()->put('kiosk_instance_id', $cookieId);
    }

    public static function make(int $instanceId): SymfonyCookie
    {
        $minutes = max(1, (int) config('kiosk.pairing_lifetime_minutes'));

        return cookie(
            (string) config('kiosk.cookie'),
            json_encode([
                'instance_id' => $instanceId,
                'expires_at' => now()->addMinutes($minutes)->toIso8601String(),
            ], JSON_THROW_ON_ERROR),
            $minutes,
            '/',
            config('session.domain'),
            self::secure(),
            true,
            false,
            'lax',
        );
    }

    public static function forgetCookie(): SymfonyCookie
    {
        return cookie(
            (string) config('kiosk.cookie'),
            '',
            -2628000,
            '/',
            config('session.domain'),
            self::secure(),
            true,
            false,
            'lax',
        );
    }

    private static function activeInstanceId(mixed $id): bool
    {
        return IpadInstance::query()
            ->whereKey($id)
            ->where('is_active', true)
            ->exists();
    }

    private static function instanceIdFromCookie(Request $request): ?int
    {
        $raw = $request->cookie((string) config('kiosk.cookie'));

        if (! is_string($raw) || $raw === '') {
            return null;
        }

        $payload = json_decode($raw, true);

        if (! is_array($payload) || ! isset($payload['instance_id'], $payload['expires_at'])) {
            self::forget();

            return null;
        }

        try {
            $expiresAt = Carbon::parse($payload['expires_at']);
        } catch (\Throwable) {
            self::forget();

            return null;
        }

        if ($expiresAt->lessThanOrEqualTo(now())) {
            self::forget();

            return null;
        }

        return (int) $payload['instance_id'];
    }

    private static function secure(): ?bool
    {
        $secure = config('session.secure');

        return $secure === null ? null : (bool) $secure;
    }
}
