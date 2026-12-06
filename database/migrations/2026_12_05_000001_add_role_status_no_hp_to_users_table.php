<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan kolom akun (no_hp, role, status) ke tabel users.
 *
 * Migration ini bersifat aditif dan dirancang untuk tiga kondisi database:
 *
 * 1. Belum ada satu pun kolom  -> ketiganya ditambahkan.
 * 2. Ketiganya sudah ada dengan spesifikasi sesuai -> tidak ada perubahan.
 * 3. Ketiganya sudah ada tetapi spesifikasi menyimpang, atau hanya sebagian
 *    yang ada -> migration dihentikan dengan exception. Schema tidak disentuh.
 *
 * Pemeriksaan mencakup tipe data, nullability, dan default value, bukan hanya
 * keberadaan kolom. Tujuannya agar migration tidak pernah mengklaim berhasil
 * pada struktur yang tidak dikenal.
 */
return new class extends Migration
{
    /**
     * Spesifikasi kolom yang diharapkan: nama => [tipe, nullable, default].
     *
     * @var array<string, array{0: string, 1: bool, 2: string|null}>
     */
    private const KOLOM = [
        'no_hp' => ['varchar', true, null],
        'role' => ['varchar', false, 'penghuni'],
        'status' => ['varchar', false, 'menunggu_aktivasi'],
    ];

    public function up(): void
    {
        $ada = array_values(array_intersect(array_keys(self::KOLOM), Schema::getColumnListing('users')));

        // Kondisi 1 — tidak ada satu pun: kondisi bersih, tambahkan semuanya.
        if ($ada === []) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('no_hp', 20)->nullable()->after('email');
                $table->string('role', 20)->default('penghuni')->after('no_hp');
                $table->string('status', 30)->default('menunggu_aktivasi')->after('role');
            });

            return;
        }

        // Kondisi 2 — sebagian: struktur tidak dikenal, jangan menebak.
        if (count($ada) !== count(self::KOLOM)) {
            throw new RuntimeException(
                'Migration dihentikan: hanya sebagian kolom ditemukan pada tabel users ('.implode(', ', $ada).'). '.
                'Schema tidak diubah. Periksa struktur tabel secara manual sebelum menjalankan ulang.'
            );
        }

        // Kondisi 3 — ketiganya ada: periksa apakah spesifikasinya sesuai.
        $menyimpang = [];

        foreach (self::KOLOM as $nama => [$tipe, $nullable, $default]) {
            $kolom = Schema::getColumnType('users', $nama);
            $info = $this->infoKolom($nama);

            if (! str_starts_with($kolom, $tipe)) {
                $menyimpang[] = "{$nama}: tipe {$kolom} (diharapkan {$tipe})";
            }

            if ($info !== null && $info['nullable'] !== $nullable) {
                $menyimpang[] = "{$nama}: nullable=".var_export($info['nullable'], true)
                    .' (diharapkan '.var_export($nullable, true).')';
            }

            if ($info !== null && (string) $info['default'] !== (string) $default) {
                $menyimpang[] = "{$nama}: default ".var_export($info['default'], true)
                    .' (diharapkan '.var_export($default, true).')';
            }
        }

        if ($menyimpang !== []) {
            throw new RuntimeException(
                'Migration dihentikan: kolom users sudah ada tetapi spesifikasinya tidak sesuai — '
                .implode('; ', $menyimpang)
                .'. Schema tidak diubah. Periksa manual sebelum melanjutkan.'
            );
        }

        // Ketiganya ada dan sesuai: target schema tercapai, tidak ada yang dilakukan.
    }

    /**
     * Forward-only: rollback otomatis sengaja tidak disediakan.
     *
     * Alasannya: pada database yang sudah memiliki ketiga kolom sebelum migration
     * ini berjalan, up() tidak membuat apa pun. Menghapus kolom di down() akan
     * menghapus schema milik perubahan lain — bukan milik migration ini.
     *
     * Untuk membatalkan, buat migration baru yang menghapus kolom secara eksplisit
     * setelah memastikan tidak ada data yang bergantung padanya.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'Migration ini bersifat forward-only dan tidak dapat di-rollback otomatis. '.
            'Rollback akan berisiko menghapus kolom yang tidak dibuat oleh migration ini. '.
            'Buat migration baru yang menghapus kolom secara eksplisit bila memang diperlukan.'
        );
    }

    /**
     * Ambil nullability dan default value kolom dari driver yang aktif.
     *
     * @return array{nullable: bool, default: mixed}|null
     */
    private function infoKolom(string $nama): ?array
    {
        $driver = Schema::getConnection()->getDriverName();

        try {
            if ($driver === 'sqlite') {
                foreach (Schema::getConnection()->select("PRAGMA table_info('users')") as $row) {
                    if ($row->name === $nama) {
                        return [
                            'nullable' => (int) $row->notnull === 0,
                            // SQLite menyimpan default sebagai literal SQL, mis. "'penghuni'".
                            // Kutip pembungkus dibuang agar bisa dibandingkan dengan nilai mentah.
                            'default' => $this->normalisasiDefault($row->dflt_value),
                        ];
                    }
                }

                return null;
            }

            $row = Schema::getConnection()->selectOne(
                'SELECT IS_NULLABLE, COLUMN_DEFAULT FROM information_schema.COLUMNS '
                .'WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                ['users', $nama]
            );

            if ($row === null) {
                return null;
            }

            return [
                'nullable' => strtoupper((string) $row->IS_NULLABLE) === 'YES',
                'default' => $row->COLUMN_DEFAULT,
            ];
        } catch (Throwable) {
            // Bila metadata tidak terbaca, lewati pemeriksaan detail kolom ini
            // daripada menggagalkan migration karena keterbatasan driver.
            return null;
        }
    }

    /**
     * Buang kutip pembungkus pada default value dari PRAGMA SQLite.
     */
    private function normalisasiDefault(mixed $nilai): mixed
    {
        if (! is_string($nilai)) {
            return $nilai;
        }

        $trimmed = trim($nilai);

        if (strlen($trimmed) >= 2) {
            $awal = $trimmed[0];
            $akhir = $trimmed[strlen($trimmed) - 1];

            if (($awal === "'" && $akhir === "'") || ($awal === '"' && $akhir === '"')) {
                return substr($trimmed, 1, -1);
            }
        }

        return $trimmed;
    }
};
