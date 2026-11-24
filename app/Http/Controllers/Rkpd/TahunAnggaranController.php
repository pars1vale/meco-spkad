<?php

namespace App\Http\Controllers\Rkpd;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Rkpd\TahunAnggaran;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TahunAnggaranController extends Controller
{
    public function index()
    {
        $data = TahunAnggaran::orderByDesc('tahun')->get();
        return view('rkpd.tahun-anggaran.index', compact('data'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'tahun' => 'required|digits:4|integer|between:1901,2155|unique:tahun_anggaran,tahun',
            'active' => 'nullable|boolean',
        ], [
            'tahun.required' => 'Tahun wajib diisi.',
            'tahun.digits' => 'Tahun harus 4 digit.',
            'tahun.integer' => 'Tahun harus berupa angka.',
            'tahun.between' => 'Tahun harus antara 1901 sampai 2155.',
            'tahun.unique' => 'Tahun anggaran tersebut sudah ada.',
            'active.boolean' => 'Status aktif tidak valid.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal menambah data tahun anggaran. Silakan periksa input Anda.');
        }

        try {
            DB::transaction(function () use ($request) {
                $active = $request->boolean('active');

                // Hanya boleh ada satu tahun anggaran aktif
                if ($active) {
                    TahunAnggaran::where('active', true)->update(['active' => false]);
                }

                TahunAnggaran::create([
                    'tahun' => $request->tahun,
                    'active' => $active,
                ]);
            });

            return redirect()->route('rkpd.tahun-anggaran.index')
                ->with('success', 'Data tahun anggaran berhasil ditambahkan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal menambah data tahun anggaran. ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        try {
            $tahunAnggaran = TahunAnggaran::findOrFail($id);
            return view('rkpd.tahun-anggaran.edit', compact('tahunAnggaran'));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.tahun-anggaran.index')
                ->with('error', 'Data tahun anggaran tidak ditemukan.');
        }
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'tahun' => [
                'required', 'digits:4', 'integer', 'between:1901,2155',
                Rule::unique('tahun_anggaran', 'tahun')->ignore($id),
            ],
            'active' => 'nullable|boolean',
        ], [
            'tahun.required' => 'Tahun wajib diisi.',
            'tahun.digits' => 'Tahun harus 4 digit.',
            'tahun.integer' => 'Tahun harus berupa angka.',
            'tahun.between' => 'Tahun harus antara 1901 sampai 2155.',
            'tahun.unique' => 'Tahun anggaran tersebut sudah ada.',
            'active.boolean' => 'Status aktif tidak valid.',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal memperbarui data tahun anggaran. Silakan periksa input Anda.');
        }

        try {
            DB::transaction(function () use ($request, $id) {
                $tahunAnggaran = TahunAnggaran::findOrFail($id);
                $active = $request->boolean('active');

                if ($active) {
                    TahunAnggaran::where('active', true)
                        ->where('id', '!=', $tahunAnggaran->id)
                        ->update(['active' => false]);
                }

                $tahunAnggaran->update([
                    'tahun' => $request->tahun,
                    'active' => $active,
                ]);
            });

            return redirect()->route('rkpd.tahun-anggaran.index')
                ->with('success', 'Data tahun anggaran berhasil diperbarui.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.tahun-anggaran.index')
                ->with('error', 'Data tahun anggaran tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui data tahun anggaran. ' . $e->getMessage());
        }
    }

    public function setActive($id)
    {
        try {
            DB::transaction(function () use ($id) {
                $tahunAnggaran = TahunAnggaran::findOrFail($id);

                TahunAnggaran::where('active', true)->update(['active' => false]);
                $tahunAnggaran->update(['active' => true]);
            });

            return redirect()->back()
                ->with('success', 'Tahun anggaran aktif berhasil diubah.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->back()
                ->with('error', 'Data tahun anggaran tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal mengubah tahun anggaran aktif. ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            $tahunAnggaran = TahunAnggaran::findOrFail($id);

            // Cek apakah tahun anggaran sudah dipakai di jadwal
            if ($tahunAnggaran->jadwals()->exists()) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus tahun anggaran karena masih digunakan pada jadwal.');
            }

            $tahun = $tahunAnggaran->tahun;
            $tahunAnggaran->delete();

            return redirect()->route('rkpd.tahun-anggaran.index')
                ->with('success', "Data tahun anggaran '{$tahun}' berhasil dihapus.");
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->back()
                ->with('error', 'Data tahun anggaran tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal menghapus data tahun anggaran. ' . $e->getMessage());
        }
    }

    public function bulkDelete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:tahun_anggaran,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->with('error', 'Data yang dipilih tidak valid.');
        }

        try {
            $ids = $request->ids;

            // Cek apakah ada tahun anggaran yang sudah dipakai di jadwal
            $dipakai = TahunAnggaran::whereIn('id', $ids)
                ->whereHas('jadwals')
                ->pluck('tahun')
                ->toArray();

            if (!empty($dipakai)) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus tahun: ' . implode(', ', $dipakai) . ' karena masih digunakan pada jadwal.');
            }

            $deletedCount = TahunAnggaran::whereIn('id', $ids)->delete();

            return redirect()->back()
                ->with('success', "{$deletedCount} data tahun anggaran berhasil dihapus.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal menghapus data tahun anggaran. ' . $e->getMessage());
        }
    }
}