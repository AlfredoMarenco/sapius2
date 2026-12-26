<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInvoicingEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('invoicing.enabled', false)) {
            abort(404);
        }

        return $next($request);
    }
}
