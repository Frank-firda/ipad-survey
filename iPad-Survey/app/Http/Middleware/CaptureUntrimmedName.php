<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CaptureUntrimmedName
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->exists('name')) {
            $request->attributes->set('untrimmed_name', $request->input('name'));
        }

        return $next($request);
    }
}
