<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Hak akses per peran. Contoh di routes: ->middleware('role:pemilik,staf') atau 'role:pemilik'.
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, $roles, true)) {
            abort(403, 'Halaman ini tidak bisa dibuka dengan akun ' . ($user?->roleLabel() ?? 'tamu') . '.');
        }

        return $next($request);
    }
}
