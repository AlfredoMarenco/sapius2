<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

class HandleAppearance
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $userSet = $request->cookie('appearance_user_set_v2') === '1';
        $cookieAppearance = $request->cookie('appearance');
        $appearance = ($userSet && in_array($cookieAppearance, ['light', 'dark', 'system'], true))
            ? $cookieAppearance
            : 'light';

        View::share('appearance', $appearance);

        return $next($request);
    }
}
