<?php

namespace App\Http\Controllers\Rkpd;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Rkpd\Jadwal;
use App\Models\Rkpd\PeriodeRpjmd;
use App\Models\Rkpd\SubTahap;
use App\Models\Rkpd\Tahap;
use App\Models\Rkpd\TahunAnggaran;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class JadwalController extends Controller
{
    private function rules()
    {
        return [
            'id_tahun_anggaran' => 'required|integer|exists:tahun_anggaran,id',
            'id_periode' => 'nullable|integer|exists:periode_rpjmd,id',
            'id_tahap' => 'required|integer|exists:tahap,id',
            'id_sub_tahap' => 'required|integer|exists:sub_tahap,id',
            'id_jadwal_sumber' => 'nullable|integer|exists:jadwal,id',
            'nama_jadwal' => 'required|max:255',
            'metode_penyusunan' => 'nullable|max:255',
            'waktu_mulai' => 'required|date',
            'waktu_selesai' => 'required|date|after:waktu_mulai',
            'is_locked' => 'nullable|boolean',
            'allow_sub_kegiatan' => 'nullable|boolean',
            'allow_rincian_belanja' => 'nullable|boolean',
            'allow_rak' => 'nullable|boolean',
            'is_dpa_aktif' => 'nullable|boolean',
        ];
    }

    private function messages()
    {
        return [
            'id_tahun_anggaran.required' => 'Tahun anggaran wajib dipilih.',
            'id_tahun_anggaran.exists' => 'Tahun anggaran tidak valid.',
            'id_periode.exists' => 'Periode RPJMD tidak valid.',
            'id_tahap.required' => 'Tahap wajib dipilih.',
            'id_tahap.exists' => 'Tahap tidak valid.',
            'id_sub_tahap.required' => 'Sub tahap wajib dipilih.',
            'id_sub_tahap.exists' => 'Sub tahap tidak valid.',
            'id_jadwal_sumber.exists' => 'Jadwal sumber tidak valid.',
            'nama_jadwal.required' => 'Nama jadwal wajib diisi.',
            'nama_jadwal.max' => 'Nama jadwal maksimal 255 karakter.',
            'metode_penyusunan.max' => 'Metode penyusunan maksimal 255 karakter.',
            'waktu_mulai.required' => 'Waktu mulai wajib diisi.',
            'waktu_mulai.date' => 'Waktu mulai tidak valid.',
            'waktu_selesai.required' => 'Waktu selesai wajib diisi.',
            'waktu_selesai.date' => 'Waktu selesai tidak valid.',
            'waktu_selesai.after' => 'Waktu selesai harus setelah waktu mulai.',
        ];
    }

    private function buatValidator(Request $request, $ignoreId = null)
    {
        $validator = Validator::make($request->all(), $this->rules(), $this->messages());

        $validator->after(function ($v) use ($request, $ignoreId) {
            // Sub tahap harus milik tahap yang dipilih
            if ($request->filled('id_tahap') && $request->filled('id_sub_tahap')) {
                $cocok = SubTahap::where('id', $request->id_sub_tahap)
                    ->where('id_tahap', $request->id_tahap)
                    ->exists();
                if (!$cocok) {
                    $v->errors()->add('id_sub_tahap', 'Sub tahap tidak sesuai dengan tahap yang dipilih.');
                }
            }

            // Jadwal tidak boleh menjadi sumber bagi dirinya sendiri
            if ($ignoreId && (int) $request->id_jadwal_sumber === (int) $ignoreId) {
                $v->errors()->add('id_jadwal_sumber', 'Jadwal tidak boleh menjadi sumber bagi dirinya sendiri.');
            }
        });

        return $validator;
    }

    private function payload(Request $request)
    {
        return [
            'id_tahun_anggaran' => $request->id_tahun_anggaran,
            'id_periode' => $request->id_periode ?: null,
            'id_tahap' => $request->id_tahap,
            'id_sub_tahap' => $request->id_sub_tahap,
            'id_jadwal_sumber' => $request->id_jadwal_sumber ?: null,
            'nama_jadwal' => $request->nama_jadwal,
            'metode_penyusunan' => $request->metode_penyusunan ?: null,
            'waktu_mulai' => $request->waktu_mulai,
            'waktu_selesai' => $request->waktu_selesai,
            'is_locked' => $request->boolean('is_locked'),
            'allow_sub_kegiatan' => $request->boolean('allow_sub_kegiatan'),
            'allow_rincian_belanja' => $request->boolean('allow_rincian_belanja'),
            'allow_rak' => $request->boolean('allow_rak'),
            'is_dpa_aktif' => $request->boolean('is_dpa_aktif'),
        ];
    }

    private function formData($excludeId = null)
    {
        return [
            'tahunList' => TahunAnggaran::orderByDesc('tahun')->get(),
            'periodeList' => PeriodeRpjmd::orderByDesc('tahun_awal')->get(),
            'tahapList' => Tahap::orderBy('urutan')->orderBy('id')->get(),
            'subTahapList' => SubTahap::orderBy('id_tahap')->orderBy('id')->get(),
            'sumberList' => Jadwal::with('tahunAnggaran')
                ->when($excludeId, fn($q) => $q->where('id', '!=', $excludeId))
                ->orderByDesc('waktu_mulai')
                ->get(),
        ];
    }

    public function index()
    {
        $data = Jadwal::with(['tahunAnggaran', 'periode', 'tahap', 'subTahap'])
            ->orderByDesc('waktu_mulai')
            ->get();

        return view('rkpd.jadwal.index', array_merge(['data' => $data], $this->formData()));
    }

    public function store(Request $request)
    {
        $validator = $this->buatValidator($request);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal menambah data jadwal. Silakan periksa input Anda.');
        }

        try {
            DB::transaction(function () use ($request) {
                Jadwal::create($this->payload($request));
            });

            return redirect()->route('rkpd.jadwal.index')
                ->with('success', 'Data jadwal berhasil ditambahkan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal menambah data jadwal. ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        try {
            $jadwal = Jadwal::findOrFail($id);

            if ($jadwal->is_locked) {
                return redirect()->route('rkpd.jadwal.index')
                    ->with('error', 'Jadwal sedang dikunci. Buka kunci terlebih dahulu untuk mengedit.');
            }

            return view('rkpd.jadwal.edit', array_merge(['jadwal' => $jadwal], $this->formData($jadwal->id)));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.jadwal.index')
                ->with('error', 'Data jadwal tidak ditemukan.');
        }
    }

    public function update(Request $request, $id)
    {
        $validator = $this->buatValidator($request, $id);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal memperbarui data jadwal. Silakan periksa input Anda.');
        }

        try {
            $jadwal = Jadwal::findOrFail($id);

            if ($jadwal->is_locked) {
                return redirect()->route('rkpd.jadwal.index')
                    ->with('error', 'Jadwal sedang dikunci. Buka kunci terlebih dahulu untuk mengedit.');
            }

            $jadwal->update($this->payload($request));

            return redirect()->route('rkpd.jadwal.index')
                ->with('success', 'Data jadwal berhasil diperbarui.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.jadwal.index')
                ->with('error', 'Data jadwal tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui data jadwal. ' . $e->getMessage());
        }
    }

    public function toggleLock($id)
    {
        try {
            $jadwal = Jadwal::findOrFail($id);
            $jadwal->update(['is_locked' => !$jadwal->is_locked]);

            return redirect()->back()
                ->with('success', $jadwal->is_locked ? 'Jadwal berhasil dikunci.' : 'Kunci jadwal berhasil dibuka.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->back()->with('error', 'Data jadwal tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal mengubah status kunci. ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            $jadwal = Jadwal::findOrFail($id);

            if ($jadwal->is_locked) {
                return redirect()->back()
                    ->with('error', 'Jadwal sedang dikunci dan tidak dapat dihapus.');
            }

            if ($jadwal->turunan()->exists()) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus jadwal karena masih menjadi sumber bagi jadwal lain.');
            }

            $nama = $jadwal->nama_jadwal;
            $jadwal->delete();

            return redirect()->route('rkpd.jadwal.index')
                ->with('success', "Data jadwal '{$nama}' berhasil dihapus.");
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->back()->with('error', 'Data jadwal tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menghapus data jadwal. ' . $e->getMessage());
        }
    }

    public function bulkDelete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:jadwal,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', 'Data yang dipilih tidak valid.');
        }

        try {
            $ids = $request->ids;

            $terkunci = Jadwal::whereIn('id', $ids)->where('is_locked', true)->pluck('nama_jadwal')->toArray();
            if (!empty($terkunci)) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus jadwal terkunci: ' . implode(', ', $terkunci) . '.');
            }

            // Jadwal yang masih jadi sumber bagi jadwal lain di luar yang ikut dihapus
            $dipakai = Jadwal::whereIn('id', $ids)
                ->whereHas('turunan', fn($q) => $q->whereNotIn('id', $ids))
                ->pluck('nama_jadwal')
                ->toArray();
            if (!empty($dipakai)) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus jadwal: ' . implode(', ', $dipakai) . ' karena masih menjadi sumber bagi jadwal lain.');
            }

            $deletedCount = DB::transaction(fn() => Jadwal::whereIn('id', $ids)->delete());

            return redirect()->back()
                ->with('success', "{$deletedCount} data jadwal berhasil dihapus.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal menghapus data jadwal. ' . $e->getMessage());
        }
    }
}