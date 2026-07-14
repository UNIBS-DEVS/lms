<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;


class SetTenant
{
    public function handle(Request $request, Closure $next)
    {
        if (session()->has('client_code')) {

            app(\App\Services\TenantService::class)
                ->setTenant(session('client_code'));

            return $next($request);
        }

        $clientCode = $request->header('X-Client-Code');

        if ($clientCode) {

            app(\App\Services\TenantService::class)
                ->setTenant($clientCode);

            return $next($request);
        }

        return $next($request);
    }
}
