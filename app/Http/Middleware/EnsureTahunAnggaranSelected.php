<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureTahunAnggaranSelected
{
    public function handle(Request $request, Closure $next)
    {
        // Akun yang dinonaktifkan lewat Manajemen User diputus pada request berikutnya
        if (auth()->check() && ! auth()->user()->active) {
            auth()->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->expectsJson()
                ? response()->json(['message' => 'Akun Anda dinonaktifkan.'], 401)
                : redirect()->route('login');
        }

        // Jika sudah login tapi belum pilih tahun anggaran
        if (auth()->check() && ! session()->has('tahun_anggaran')) {
            // Izinkan akses ke route pilih tahun & logout saja
            if (! $request->routeIs('tahun-anggaran.*') && ! $request->routeIs('logout')) {
                return redirect()->route('tahun-anggaran.pilih');
            }
        }

        return $next($request);
    }
}
