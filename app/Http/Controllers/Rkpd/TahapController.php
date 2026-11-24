<?php

namespace App\Http\Controllers\Rkpd;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Rkpd\Tahap;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TahapController extends Controller
{
    private function rules()
    {
        return [
            'nama_tahap' => 'required|max:255',
            'modul' => ['required', Rule::in(Tahap::MODUL)],
            'urutan' => 'required|integer|min:0',
        ];
    }

    private function messages()
    {
        return [
            'nama_tahap.required' => 'Nama tahap wajib diisi.',
            'nama_tahap.max' => 'Nama tahap maksimal 255 karakter.',
            'modul.required' => 'Modul wajib dipilih.',
            'modul.in' => 'Modul tidak valid.',
            'urutan.required' => 'Urutan wajib diisi.',
            'urutan.integer' => 'Urutan harus berupa angka.',
            'urutan.min' => 'Urutan tidak boleh negatif.',
        ];
    }

    public function index()
    {
        $data = Tahap::orderBy('urutan')->orderBy('id')->get();
        $modulList = Tahap::MODUL;
        return view('rkpd.tahap.index', compact('data', 'modulList'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), $this->rules(), $this->messages());

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal menambah data tahap. Silakan periksa input Anda.');
        }

        try {
            DB::transaction(function () use ($request) {
                Tahap::create($request->only('nama_tahap', 'modul', 'urutan'));
            });

            return redirect()->route('rkpd.tahap.index')
                ->with('success', 'Data tahap berhasil ditambahkan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal menambah data tahap. ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        try {
            $tahap = Tahap::findOrFail($id);
            $modulList = Tahap::MODUL;
            return view('rkpd.tahap.edit', compact('tahap', 'modulList'));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.tahap.index')
                ->with('error', 'Data tahap tidak ditemukan.');
        }
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), $this->rules(), $this->messages());

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal memperbarui data tahap. Silakan periksa input Anda.');
        }

        try {
            $tahap = Tahap::findOrFail($id);
            $tahap->update($request->only('nama_tahap', 'modul', 'urutan'));

            return redirect()->route('rkpd.tahap.index')
                ->with('success', 'Data tahap berhasil diperbarui.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.tahap.index')
                ->with('error', 'Data tahap tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui data tahap. ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            $tahap = Tahap::findOrFail($id);

            if ($tahap->subTahaps()->exists()) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus tahap karena masih memiliki sub tahap terkait.');
            }

            if ($tahap->jadwals()->exists()) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus tahap karena masih digunakan pada jadwal.');
            }

            $nama = $tahap->nama_tahap;
            $tahap->delete();

            return redirect()->route('rkpd.tahap.index')
                ->with('success', "Data tahap '{$nama}' berhasil dihapus.");
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->back()->with('error', 'Data tahap tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menghapus data tahap. ' . $e->getMessage());
        }
    }

    public function bulkDelete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:tahap,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', 'Data yang dipilih tidak valid.');
        }

        try {
            $ids = $request->ids;

            $punyaRelasi = Tahap::whereIn('id', $ids)
                ->where(function ($q) {
                    $q->whereHas('subTahaps')->orWhereHas('jadwals');
                })
                ->pluck('nama_tahap')
                ->toArray();

            if (!empty($punyaRelasi)) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus tahap: ' . implode(', ', $punyaRelasi) . ' karena masih memiliki sub tahap atau dipakai pada jadwal.');
            }

            $deletedCount = Tahap::whereIn('id', $ids)->delete();

            return redirect()->back()
                ->with('success', "{$deletedCount} data tahap berhasil dihapus.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal menghapus data tahap. ' . $e->getMessage());
        }
    }
}