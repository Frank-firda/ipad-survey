<?php

namespace App\Http\Middleware;

use App\Support\KioskPairing;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestoreKioskPairing
{
    /**
     * Restore a paired iPad from its long-lived cookie when the session is gone,
     * and drop the pairing when that iPad is inactive or deleted.
     */
    public function handle(Request $request, Closure $next): Response
    {
        KioskPairing::restore($request);

        return $next($request);
    }
}
