<?php

namespace App\Http\Middleware;

use App\Support\Utm;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

class CaptureUtm
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->isMethod('GET') && ($cookie = Utm::cookie($request))) {
            Cookie::queue($cookie);
        }

        return $next($request);
    }
}
