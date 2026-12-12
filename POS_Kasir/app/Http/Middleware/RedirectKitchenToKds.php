<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keep kitchen (dapur) accounts out of the owner / kasir area.
 *
 * The kitchen only works the KDS; without this a dapur login could open the
 * owner dashboard, reports and stock pages through the plain `auth` routes.
 */
class RedirectKitchenToKds
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isKitchen()) {
            if ($request->expectsJson()) {
                return ApiResponse::error('Akun dapur hanya dapat membuka layar dapur (KDS)', 403);
            }

            return redirect()->route('dapur.dashboard');
        }

        return $next($request);
    }
}
