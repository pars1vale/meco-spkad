<?php

namespace App\Http\Controllers\Rkpd;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Rkpd\PeriodeRpjmd;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class PeriodeRpjmdController extends Controller
{
    private function rules()
    {
        return [
            'tahun_awal' => 'required|integer|digits:4|between:1901,2155',
            'tahun_akhir' => 'required|integer|digits:4|between:1901,2155|gte:tahun_awal',
        ];
    }

    private function messages()
    {
        return [
            'tahun_awal.required' => 'Tahun awal wajib diisi.',
            'tahun_awal.integer' => 'Tahun awal harus berupa angka.',
            'tahun_awal.digits' => 'Tahun awal harus 4 digit.',
            'tahun_awal.between' => 'Tahun awal harus antara 1901 sampai 2155.',
            'tahun_akhir.required' => 'Tahun akhir wajib diisi.',
            'tahun_akhir.integer' => 'Tahun akhir harus berupa angka.',
            'tahun_akhir.digits' => 'Tahun akhir harus 4 digit.',
            'tahun_akhir.between' => 'Tahun akhir harus antara 1901 sampai 2155.',
            'tahun_akhir.gte' => 'Tahun akhir tidak boleh lebih kecil dari tahun awal.',
        ];
    }

    // Cek apakah rentang tahun bertabrakan dengan periode lain
    private function isOverlap($awal, $akhir, $ignoreId = null)
    {
        return PeriodeRpjmd::where('tahun_awal', '<=', $akhir)
            ->where('tahun_akhir', '>=', $awal)
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();
    }

    public function index()
    {
        $data = PeriodeRpjmd::orderByDesc('tahun_awal')->get();
        return view('rkpd.periode-rpjmd.index', compact('data'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), $this->rules(), $this->messages());

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal menambah data periode RPJMD. Silakan periksa input Anda.');
        }

        if ($this->isOverlap($request->tahun_awal, $request->tahun_akhir)) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Rentang tahun bertabrakan dengan periode RPJMD yang sudah ada.');
        }

        try {
            DB::transaction(function () use ($request) {
                PeriodeRpjmd::create([
                    'tahun_awal' => $request->tahun_awal,
                    'tahun_akhir' => $request->tahun_akhir,
                ]);
            });

            return redirect()->route('rkpd.periode-rpjmd.index')
                ->with('success', 'Data periode RPJMD berhasil ditambahkan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal menambah data periode RPJMD. ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        try {
            $periode = PeriodeRpjmd::findOrFail($id);
            return view('rkpd.periode-rpjmd.edit', compact('periode'));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.periode-rpjmd.index')
                ->with('error', 'Data periode RPJMD tidak ditemukan.');
        }
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), $this->rules(), $this->messages());

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal memperbarui data periode RPJMD. Silakan periksa input Anda.');
        }

        if ($this->isOverlap($request->tahun_awal, $request->tahun_akhir, $id)) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Rentang tahun bertabrakan dengan periode RPJMD yang sudah ada.');
        }

        try {
            $periode = PeriodeRpjmd::findOrFail($id);
            $periode->update([
                'tahun_awal' => $request->tahun_awal,
                'tahun_akhir' => $request->tahun_akhir,
            ]);

            return redirect()->route('rkpd.periode-rpjmd.index')
                ->with('success', 'Data periode RPJMD berhasil diperbarui.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.periode-rpjmd.index')
                ->with('error', 'Data periode RPJMD tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui data periode RPJMD. ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            $periode = PeriodeRpjmd::findOrFail($id);

            if ($periode->jadwals()->exists()) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus periode karena masih digunakan pada jadwal.');
            }

            $label = $periode->label;
            $periode->delete();

            return redirect()->route('rkpd.periode-rpjmd.index')
                ->with('success', "Data periode '{$label}' berhasil dihapus.");
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->back()
                ->with('error', 'Data periode RPJMD tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal menghapus data periode RPJMD. ' . $e->getMessage());
        }
    }

    public function bulkDelete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:periode_rpjmd,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()
                ->with('error', 'Data yang dipilih tidak valid.');
        }

        try {
            $ids = $request->ids;

            $dipakai = PeriodeRpjmd::whereIn('id', $ids)
                ->whereHas('jadwals')
                ->get()
                ->map(fn($p) => $p->label)
                ->toArray();

            if (!empty($dipakai)) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus periode: ' . implode(', ', $dipakai) . ' karena masih digunakan pada jadwal.');
            }

            $deletedCount = PeriodeRpjmd::whereIn('id', $ids)->delete();

            return redirect()->back()
                ->with('success', "{$deletedCount} data periode RPJMD berhasil dihapus.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal menghapus data periode RPJMD. ' . $e->getMessage());
        }
    }
}