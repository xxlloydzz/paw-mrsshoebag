<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Halaman pelanggan. Pemilik dan staf yang membukanya diarahkan ke panel toko.
class EnsureCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->isInternal()) {
            return redirect()->route('admin.dashboard');
        }

        return $next($request);
    }
}
