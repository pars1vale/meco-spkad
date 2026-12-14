<?php

namespace App\Support\DataTables;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pemrosesan server-side DataTables (draw/start/length/search/order) di atas Eloquent Builder.
 *
 *   return DataTablesServer::respon($request, $query,
 *       kolom: ['kode' => 'urusan.kode_urusan', 'nama' => 'urusan.nama_urusan'],   // data DataTables => kolom SQL
 *       cari: ['urusan.kode_urusan', 'urusan.nama_urusan'],
 *       baris: fn ($m) => [...],
 *   );
 */
class DataTablesServer
{
    private const PANJANG_MAKS = 500;

    /**
     * @param  array<string, string>  $kolom  nama kolom DataTables (columns[i][data]) => ekspresi SQL untuk urut
     * @param  array<int, string>  $cari  kolom SQL untuk pencarian global (LIKE)
     * @param  \Closure(mixed): array  $baris
     */
    public static function respon(Request $request, Builder $query, array $kolom, array $cari, \Closure $baris, ?string $urutDefault = null): JsonResponse
    {
        $total = (clone $query)->toBase()->getCountForPagination();

        $kata = trim((string) data_get($request->input('search'), 'value', ''));
        if ($kata !== '' && $cari) {
            $query->where(function (Builder $q) use ($cari, $kata) {
                foreach ($cari as $k) {
                    $q->orWhere($k, 'like', '%'.addcslashes($kata, '%_\\').'%');
                }
            });
        }

        $tersaring = $kata === '' ? $total : (clone $query)->toBase()->getCountForPagination();

        $diurutkan = false;
        foreach ((array) $request->input('order', []) as $o) {
            $nama = data_get($request->input('columns'), ($o['column'] ?? -1).'.data');
            if (isset($kolom[$nama])) {
                $query->orderBy($kolom[$nama], ($o['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
                $diurutkan = true;
            }
        }
        if (! $diurutkan && $urutDefault) {
            $query->orderBy($urutDefault);
        }

        $panjang = (int) $request->input('length', 10);
        $panjang = $panjang < 1 ? self::PANJANG_MAKS : min($panjang, self::PANJANG_MAKS);

        $data = $query->skip(max(0, (int) $request->input('start', 0)))->take($panjang)->get()->map($baris)->values();

        return response()->json([
            'draw' => (int) $request->input('draw'),
            'recordsTotal' => $total,
            'recordsFiltered' => $tersaring,
            'data' => $data,
        ]);
    }
}
