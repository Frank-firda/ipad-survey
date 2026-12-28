<?php

namespace App\Support;

use Illuminate\Support\Str;

class PairingCode
{
    /**
     * Canonical pairing-code form used for lookup and rate-limit keys.
     *
     * Uppercases, trims, drops internal whitespace, and normalizes dash variants
     * so equivalent submissions resolve to the same stored code.
     */
    public static function normalize(mixed $code): string
    {
        if (! is_string($code)) {
            return '';
        }

        $normalized = Str::upper(trim($code));
        $normalized = preg_replace('/\s+/u', '', $normalized) ?? '';
        $normalized = str_replace(
            ["\u{2010}", "\u{2011}", "\u{2012}", "\u{2013}", "\u{2014}", "\u{2015}", "\u{2212}"],
            '-',
            $normalized,
        );
        $normalized = preg_replace('/-{2,}/', '-', $normalized) ?? '';

        return $normalized;
    }
}
