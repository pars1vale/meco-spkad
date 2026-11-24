<?php

namespace App\Http\Controllers\Rkpd;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Rkpd\SubTahap;
use App\Models\Rkpd\Tahap;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;

class SubTahapController extends Controller
{
    private function rules()
    {
        return [
            'id_tahap' => 'required|integer|exists:tahap,id',
            'nama_sub_tahap' => 'required|max:255',
        ];
    }

    private function messages()
    {
        return [
            'id_tahap.required' => 'Tahap wajib dipilih.',
            'id_tahap.exists' => 'Tahap tidak valid.',
            'nama_sub_tahap.required' => 'Nama sub tahap wajib diisi.',
            'nama_sub_tahap.max' => 'Nama sub tahap maksimal 255 karakter.',
        ];
    }

    public function index()
    {
        $data = SubTahap::with('tahap')->orderBy('id_tahap')->orderBy('id')->get();
        $tahapList = Tahap::orderBy('urutan')->orderBy('id')->get();
        return view('rkpd.sub-tahap.index', compact('data', 'tahapList'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), $this->rules(), $this->messages());

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal menambah data sub tahap. Silakan periksa input Anda.');
        }

        try {
            DB::transaction(function () use ($request) {
                SubTahap::create($request->only('id_tahap', 'nama_sub_tahap'));
            });

            return redirect()->route('rkpd.sub-tahap.index')
                ->with('success', 'Data sub tahap berhasil ditambahkan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal menambah data sub tahap. ' . $e->getMessage());
        }
    }

    public function edit($id)
    {
        try {
            $subTahap = SubTahap::findOrFail($id);
            $tahapList = Tahap::orderBy('urutan')->orderBy('id')->get();
            return view('rkpd.sub-tahap.edit', compact('subTahap', 'tahapList'));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.sub-tahap.index')
                ->with('error', 'Data sub tahap tidak ditemukan.');
        }
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), $this->rules(), $this->messages());

        if ($validator->fails()) {
            return redirect()->back()
                ->withErrors($validator)
                ->withInput()
                ->with('error', 'Gagal memperbarui data sub tahap. Silakan periksa input Anda.');
        }

        try {
            $subTahap = SubTahap::findOrFail($id);
            $subTahap->update($request->only('id_tahap', 'nama_sub_tahap'));

            return redirect()->route('rkpd.sub-tahap.index')
                ->with('success', 'Data sub tahap berhasil diperbarui.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->route('rkpd.sub-tahap.index')
                ->with('error', 'Data sub tahap tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()
                ->withInput()
                ->with('error', 'Gagal memperbarui data sub tahap. ' . $e->getMessage());
        }
    }

    public function destroy($id)
    {
        try {
            $subTahap = SubTahap::findOrFail($id);

            if ($subTahap->jadwals()->exists()) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus sub tahap karena masih digunakan pada jadwal.');
            }

            $nama = $subTahap->nama_sub_tahap;
            $subTahap->delete();

            return redirect()->route('rkpd.sub-tahap.index')
                ->with('success', "Data sub tahap '{$nama}' berhasil dihapus.");
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return redirect()->back()->with('error', 'Data sub tahap tidak ditemukan.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Gagal menghapus data sub tahap. ' . $e->getMessage());
        }
    }

    public function bulkDelete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:sub_tahap,id',
        ]);

        if ($validator->fails()) {
            return redirect()->back()->with('error', 'Data yang dipilih tidak valid.');
        }

        try {
            $ids = $request->ids;

            $dipakai = SubTahap::whereIn('id', $ids)
                ->whereHas('jadwals')
                ->pluck('nama_sub_tahap')
                ->toArray();

            if (!empty($dipakai)) {
                return redirect()->back()
                    ->with('error', 'Tidak dapat menghapus sub tahap: ' . implode(', ', $dipakai) . ' karena masih digunakan pada jadwal.');
            }

            $deletedCount = SubTahap::whereIn('id', $ids)->delete();

            return redirect()->back()
                ->with('success', "{$deletedCount} data sub tahap berhasil dihapus.");
        } catch (\Exception $e) {
            return redirect()->back()
                ->with('error', 'Gagal menghapus data sub tahap. ' . $e->getMessage());
        }
    }
}