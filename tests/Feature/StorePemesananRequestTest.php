<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\StatusKamar;
use App\Http\Requests\StorePemesananRequest;
use App\Models\Kamar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as ValidatorInstance;
use Tests\TestCase;

/**
 * Pengujian aturan validasi StorePemesananRequest (NST-004, FR-04).
 *
 * Controller belum diuji di sini; aturan diuji langsung terhadap objek
 * FormRequest agar pesan dan struktur hasil validated() terlihat jelas.
 */
class StorePemesananRequestTest extends TestCase
{
    use RefreshDatabase;

    private StorePemesananRequest $request;

    private ?Kamar $kamar = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->request = new StorePemesananRequest;
    }

    /**
     * Kamar dibuat sekali per test agar nomor kamar unik tidak bentrok.
     */
    private function kamar(): Kamar
    {
        if ($this->kamar === null) {
            $this->kamar = new Kamar([
                'no_kamar' => '101',
                'tipe' => 'Standard',
                'kapasitas' => 1,
                'harga_bulanan' => 1500000,
            ]);
            $this->kamar->status_kamar = StatusKamar::Kosong;
            $this->kamar->save();
        }

        return $this->kamar;
    }

    /**
     * @param  array<string, mixed>  $baris
     * @return array<string, mixed>
     */
    private function detailBaris(array $baris = []): array
    {
        return array_merge([
            'id_kamar' => $this->kamar()->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-10',
            'tgl_checkout' => '2027-01-10',
        ], $baris);
    }

    /**
     * @param  array<string, mixed>  $timpa
     * @param  array<int, array<string, mixed>>|null  $details
     * @return array<string, mixed>
     */
    private function payloadValid(array $timpa = [], ?array $details = null): array
    {
        return array_merge([
            'nama_pemesan' => 'Calon Penghuni',
            'email_pemesan' => 'calon@nestora.test',
            'no_hp_pemesan' => '081234567890',
            'details' => $details ?? [$this->detailBaris()],
        ], $timpa);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function validasi(array $data): ValidatorInstance
    {
        $validator = Validator::make($data, $this->request->rules(), $this->request->messages());

        // after() hanya dijalankan FormRequest; pada Validator manual perlu dipanggil
        // eksplisit agar aturan per baris ikut teruji.
        $validator->after(function (ValidatorInstance $validator) use ($data): void {
            $request = new StorePemesananRequest;
            $request->merge($data);

            foreach ($request->after() as $callback) {
                $callback($validator);
            }
        });

        return $validator;
    }

    public function test_payload_lengkap_dan_valid_lolos_tanpa_error(): void
    {
        $validator = $this->validasi($this->payloadValid());

        $this->assertTrue($validator->passes(), json_encode($validator->errors()->all()));
    }

    public function test_field_wajib_kosong_menghasilkan_pesan_bahasa_indonesia(): void
    {
        $errors = $this->validasi([])->errors();

        $this->assertSame('Nama pemesan wajib diisi.', $errors->first('nama_pemesan'));
        $this->assertSame('Email pemesan wajib diisi.', $errors->first('email_pemesan'));
        $this->assertSame('Nomor HP pemesan wajib diisi.', $errors->first('no_hp_pemesan'));
        $this->assertSame('Pilih minimal satu kamar.', $errors->first('details'));
    }

    public function test_details_wajib_array_minimal_satu_baris(): void
    {
        $this->assertSame(
            'Pilih minimal satu kamar.',
            $this->validasi($this->payloadValid(['details' => []]))->errors()->first('details')
        );

        $this->assertSame(
            'Rincian kamar tidak valid.',
            $this->validasi($this->payloadValid(['details' => 'bukan-array']))->errors()->first('details')
        );
    }

    public function test_batas_panjang_nama_dan_email_ditegakkan(): void
    {
        $validator = $this->validasi($this->payloadValid([
            'nama_pemesan' => str_repeat('a', 101),
            'email_pemesan' => str_repeat('a', 140).'@nestora.test',
        ]));

        $this->assertSame('Nama pemesan maksimal 100 karakter.', $validator->errors()->first('nama_pemesan'));
        $this->assertSame('Email pemesan maksimal 150 karakter.', $validator->errors()->first('email_pemesan'));
    }

    public function test_email_harus_berformat_valid(): void
    {
        $validator = $this->validasi($this->payloadValid(['email_pemesan' => 'bukan-email']));

        $this->assertSame('Format email pemesan tidak valid.', $validator->errors()->first('email_pemesan'));
    }

    public function test_nomor_hp_mengikuti_pola_indonesia(): void
    {
        // Ditolak: kurang dari 8 digit, lebih dari 11 digit, bukan awalan 08,
        // mengandung pemisah, atau berawalan kode negara.
        foreach (['081234567', '08123456789012', '1234567890', '0812-3456-7890', '+6281234567890', ''] as $nilai) {
            $validator = $this->validasi($this->payloadValid(['no_hp_pemesan' => $nilai]));

            $this->assertTrue(
                $validator->errors()->has('no_hp_pemesan'),
                "Nomor '{$nilai}' seharusnya ditolak."
            );
        }

        // Batas bawah (08 + 8 digit) dan batas atas (08 + 11 digit) tetap diterima.
        foreach (['0812345678', '08123456789', '081234567890', '0812345678901'] as $nilai) {
            $this->assertFalse(
                $this->validasi($this->payloadValid(['no_hp_pemesan' => $nilai]))->errors()->has('no_hp_pemesan'),
                "Nomor '{$nilai}' seharusnya diterima."
            );
        }
    }

    public function test_kamar_harus_ada_di_database_dan_berupa_integer(): void
    {
        $validator = $this->validasi($this->payloadValid([], [$this->detailBaris(['id_kamar' => 99999])]));
        $this->assertSame('Kamar yang dipilih tidak tersedia.', $validator->errors()->first('details.0.id_kamar'));

        $bukanInteger = $this->validasi($this->payloadValid([], [$this->detailBaris(['id_kamar' => 'kamar-satu'])]));
        $this->assertTrue($bukanInteger->errors()->has('details.0.id_kamar'));
    }

    public function test_kamar_yang_sama_dua_kali_ditolak(): void
    {
        $validator = $this->validasi($this->payloadValid([], [
            $this->detailBaris(),
            $this->detailBaris(),
        ]));

        $this->assertSame(
            'Kamar yang sama tidak boleh dipilih dua kali.',
            $validator->errors()->first('details.0.id_kamar')
        );
    }

    public function test_jenis_sewa_hanya_tiga_pilihan(): void
    {
        $validator = $this->validasi($this->payloadValid([], [$this->detailBaris(['jenis_sewa' => 'tahunan'])]));

        $this->assertSame(
            'Jenis sewa harus harian, mingguan, atau bulanan.',
            $validator->errors()->first('details.0.jenis_sewa')
        );

        foreach (JenisSewa::cases() as $jenis) {
            $this->assertFalse(
                $this->validasi($this->payloadValid([], [$this->detailBaris(['jenis_sewa' => $jenis->value])]))
                    ->errors()->has('details.0.jenis_sewa'),
                "Jenis sewa '{$jenis->value}' seharusnya diterima."
            );
        }
    }

    public function test_tanggal_harus_format_ymd_dan_checkout_setelah_checkin(): void
    {
        $formatSalah = $this->validasi($this->payloadValid([], [
            $this->detailBaris(['tgl_checkin' => '10-12-2026']),
        ]));

        $this->assertSame(
            'Tanggal check-in harus berformat YYYY-MM-DD.',
            $formatSalah->errors()->first('details.0.tgl_checkin')
        );

        foreach ([
            '2026-12-10' => 'sama dengan check-in',
            '2026-12-09' => 'sebelum check-in',
        ] as $checkout => $kasus) {
            $validator = $this->validasi($this->payloadValid([], [
                $this->detailBaris(['tgl_checkin' => '2026-12-10', 'tgl_checkout' => $checkout]),
            ]));

            $this->assertSame(
                'Tanggal check-out harus setelah tanggal check-in.',
                $validator->errors()->first('details.0.tgl_checkout'),
                "Check-out {$kasus} seharusnya ditolak."
            );
        }
    }

    public function test_tanggal_kalender_tidak_valid_ditolak(): void
    {
        $validator = $this->validasi($this->payloadValid([], [
            $this->detailBaris(['tgl_checkin' => '2027-02-30', 'tgl_checkout' => '2027-03-10']),
        ]));

        $this->assertTrue($validator->errors()->has('details.0.tgl_checkin'));
    }

    public function test_tiap_baris_divalidasi_terpisah(): void
    {
        $kedua = new Kamar([
            'no_kamar' => '102',
            'tipe' => 'Deluxe',
            'kapasitas' => 2,
            'harga_harian' => 200000,
        ]);
        $kedua->status_kamar = StatusKamar::Kosong;
        $kedua->save();

        $validator = $this->validasi($this->payloadValid([], [
            $this->detailBaris(),
            [
                'id_kamar' => $kedua->getKey(),
                'jenis_sewa' => JenisSewa::Harian->value,
                'tgl_checkin' => '2026-12-20',
                'tgl_checkout' => '2026-12-19',
            ],
        ]));

        $this->assertFalse($validator->errors()->has('details.0.tgl_checkout'));
        $this->assertSame(
            'Tanggal check-out harus setelah tanggal check-in.',
            $validator->errors()->first('details.1.tgl_checkout')
        );
    }

    public function test_atribut_sensitif_tidak_pernah_divalidasi_maupun_diterima(): void
    {
        $rules = array_keys($this->request->rules());

        foreach ([
            'id_user',
            'tgl_pemesanan',
            'jumlah_periode',
            'harga_satuan',
            'subtotal',
            'total_harga',
            'status_pemesanan',
            'status_sewa',
            'alasan_penolakan',
        ] as $terlarang) {
            $this->assertNotContains($terlarang, $rules, "Atribut '{$terlarang}' tidak boleh divalidasi.");
            $this->assertNotContains("details.*.{$terlarang}", $rules, "Atribut '{$terlarang}' tidak boleh divalidasi pada detail.");
        }

        $payload = $this->payloadValid([], [[
            'id_kamar' => $this->kamar()->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-10',
            'tgl_checkout' => '2027-01-10',
            'harga_satuan' => 1,
            'subtotal' => 1,
            'jumlah_periode' => 99,
            'status_sewa' => 'aktif',
        ]]);
        $payload['total_harga'] = 1;
        $payload['status_pemesanan'] = 'disetujui';
        $payload['id_user'] = 1;
        $payload['tgl_pemesanan'] = '2000-01-01';

        $validator = $this->validasi($payload);
        $this->assertTrue($validator->passes(), json_encode($validator->errors()->all()));

        $this->assertSame(['nama_pemesan', 'email_pemesan', 'no_hp_pemesan', 'details'], array_keys($validator->validated()));
        $this->assertSame(
            ['id_kamar', 'jenis_sewa', 'tgl_checkin', 'tgl_checkout'],
            array_keys($validator->validated()['details'][0])
        );
    }

    public function test_authorize_selalu_true_karena_form_publik(): void
    {
        $this->assertTrue($this->request->authorize());
    }
}
