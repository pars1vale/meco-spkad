<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pelanggaran aturan bisnis yang pesannya aman ditampilkan ke pengguna
 * (transisi status tidak sah, pemisahan tugas, penomoran belum diatur, unit di luar akses, ...).
 *
 * Dirender otomatis: request JSON → 422 {message}; selainnya kembali ke halaman sebelumnya
 * dengan flash 'error' dan input lama.
 */
class AturanBisnisException extends \DomainException
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $this->getMessage()], 422);
        }

        return back()->withInput()->with('error', $this->getMessage());
    }
}
