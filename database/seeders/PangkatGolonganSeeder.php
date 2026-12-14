<?php

namespace Database\Seeders;

use App\Models\Referensi\PangkatGolongan;
use Illuminate\Database\Seeder;

/**
 * Pangkat & golongan ASN (dipindah dari PangkatSeeder / tabel pangkat lama).
 * Idempoten: kunci kode_panggol (= golongan, mis. III/a).
 */
class PangkatGolonganSeeder extends Seeder
{
    public function run(): void
    {
        // [golongan, pangkat]
        $data = [
            ['I/a', 'Juru Muda'],
            ['I/b', 'Juru Muda Tingkat I'],
            ['I/c', 'Juru'],
            ['I/d', 'Juru Tingkat I'],
            ['II/a', 'Pengatur Muda'],
            ['II/b', 'Pengatur Muda Tingkat I'],
            ['II/c', 'Pengatur'],
            ['II/d', 'Pengatur Tingkat I'],
            ['III/a', 'Penata Muda'],
            ['III/b', 'Penata Muda TK. I'],
            ['III/c', 'Penata'],
            ['III/d', 'Penata TK. I'],
            ['IV/a', 'Pembina'],
            ['IV/b', 'Pembina TK. I'],
            ['IV/c', 'Pembina Utama Muda'],
            ['IV/d', 'Pembina Utama Madya'],
            ['IV/e', 'Pembina Utama'],
        ];

        foreach ($data as [$golongan, $pangkat]) {
            PangkatGolongan::firstOrCreate(
                ['kode_panggol' => $golongan],
                ['nama_pangkat' => $pangkat, 'nama_golongan' => $golongan]
            );
        }
    }
}
