<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Auth;
use Brian2694\Toastr\Facades\Toastr;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Session;

class LoginController extends Controller
{
    use AuthenticatesUsers;

    // Setelah login → wajib pilih tahun anggaran dulu
    protected $redirectTo = '/tahun-anggaran/pilih';

    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    /** Tampilkan halaman login */
    public function login()
    {
        return view('auth.login');
    }

    /** Proses login dengan username ATAU NIP */
    public function authenticate(Request $request)
    {
        $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
        ], [
            'username.required' => 'Username atau NIP wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        try {
            $login = $request->username;

            // Cari user berdasarkan username ATAU NIP pegawai yang ditautkan
            $user = User::where('username', $login)
                ->orWhereHas('pegawaiProfil', fn ($q) => $q->where('nip', $login))
                ->first();

            // pesan sama untuk user tidak ada / password salah: tidak membocorkan username yang terdaftar
            if (! $user || ! Auth::attempt(['username' => $user->username, 'password' => $request->password])) {
                Toastr::error('Username / NIP atau password salah.', 'Error');

                return redirect()->back()->withInput($request->only('username'));
            }

            if (! $user->active) {
                Auth::logout();
                Toastr::error('Akun Anda dinonaktifkan. Hubungi administrator.', 'Error');

                return redirect()->back()->withInput($request->only('username'));
            }

            $request->session()->regenerate();
            $authUser = Auth::user();

            // Simpan session user
            Session::put('user_id', $authUser->id);
            Session::put('username', $authUser->username);
            Session::put('nip', $authUser->nip);

            Toastr::success('Login berhasil! Silakan pilih tahun anggaran.', 'Success');

            return redirect()->intended('/tahun-anggaran/pilih');
        } catch (\Exception $e) {
            \Log::error($e);
            Toastr::error('Terjadi kesalahan saat login.', 'Error');

            return redirect()->back();
        }
    }

    /** Logout dan hapus semua session */
    public function logout(Request $request)
    {
        Session::flush();
        Auth::logout();
        Toastr::success('Logout berhasil.', 'Success');

        return redirect('login');
    }
}
