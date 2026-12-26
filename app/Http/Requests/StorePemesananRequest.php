<?php

namespace App\Http\Requests;

use App\Enums\JenisSewa;
use App\Support\Email;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Throwable;

/**
 * Validasi formulir pemesanan publik (NST-004, SRS FR-04b/§6.2.d).
 *
 * Satu pengajuan dapat memuat beberapa baris kamar. Calon Penghuni dapat
 * mengajukan pemesanan tanpa akun, sehingga authorize() selalu true.
 * FormRequest hanya memeriksa format, kelengkapan, dan tipe input; perhitungan
 * periode/harga serta ketersediaan kamar sepenuhnya milik PemesananService.
 *
 * Batas "check-in tidak boleh sebelum hari ini" sengaja tidak ditegakkan di
 * sini: Service menghitungnya dengan kalender Asia/Jakarta, sedangkan aturan
 * tanggal Laravel memakai timezone aplikasi (UTC).
 */
class StorePemesananRequest extends FormRequest
{
    /**
     * Batas atas baris kamar per pengajuan.
     */
    public const MAKS_BARIS = 10;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Hanya atribut ini yang boleh berasal dari pengguna.
     *
     * id_user, tgl_pemesanan, jumlah_periode, harga_satuan, subtotal,
     * total_harga, status_pemesanan, status_sewa, dan alasan_penolakan tidak
     * didaftarkan sehingga tidak pernah masuk hasil validated().
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'nama_pemesan' => ['required', 'string', 'max:100'],
            'email_pemesan' => ['required', 'string', 'email', 'max:150'],
            'no_hp_pemesan' => ['required', 'string', 'regex:/^08\d{8,11}$/'],
            'details' => ['required', 'array', 'min:1', 'max:'.self::MAKS_BARIS],
            'details.*.id_kamar' => ['required', 'integer', 'distinct', Rule::exists('kamar', 'id_kamar')],
            'details.*.jenis_sewa' => ['required', 'string', Rule::in(array_keys(JenisSewa::pilihan()))],
            'details.*.tgl_checkin' => ['required', 'date_format:Y-m-d'],
            'details.*.tgl_checkout' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null)
    {
        $data = parent::validated($key, $default);

        // Email disimpan dalam bentuk ternormalisasi agar pemeriksaan duplikat
        // akun dan alamat penerima email aktivasi konsisten.
        if (is_array($data) && isset($data['email_pemesan']) && is_string($data['email_pemesan'])) {
            $data['email_pemesan'] = Email::normalisasi($data['email_pemesan']) ?? $data['email_pemesan'];
        }

        return $data;
    }

    /**
     * Pembandingan check-out > check-in dilakukan per baris. Aturan `after:`
     * tidak dipakai karena tidak menangani wildcard indeks dengan andal.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $details = $this->input('details');

                if (! is_array($details)) {
                    return;
                }

                foreach ($details as $indeks => $baris) {
                    if (! is_array($baris)) {
                        continue;
                    }

                    $checkin = $baris['tgl_checkin'] ?? null;
                    $checkout = $baris['tgl_checkout'] ?? null;

                    if (! is_string($checkin) || ! is_string($checkout)) {
                        continue;
                    }

                    try {
                        $tglCheckin = CarbonImmutable::createFromFormat('!Y-m-d', $checkin);
                        $tglCheckout = CarbonImmutable::createFromFormat('!Y-m-d', $checkout);
                    } catch (Throwable) {
                        // Format salah sudah ditangkap aturan date_format.
                        continue;
                    }

                    // Baris dengan format tanggal salah sudah ditangani date_format.
                    if ($tglCheckin === false || $tglCheckout === false) {
                        continue;
                    }

                    if ($tglCheckout->lte($tglCheckin)) {
                        $validator->errors()->add(
                            "details.{$indeks}.tgl_checkout",
                            'Tanggal check-out harus setelah tanggal check-in.'
                        );
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nama_pemesan.required' => 'Nama pemesan wajib diisi.',
            'nama_pemesan.max' => 'Nama pemesan maksimal 100 karakter.',
            'email_pemesan.required' => 'Email pemesan wajib diisi.',
            'email_pemesan.email' => 'Format email pemesan tidak valid.',
            'email_pemesan.max' => 'Email pemesan maksimal 150 karakter.',
            'no_hp_pemesan.required' => 'Nomor HP pemesan wajib diisi.',
            'no_hp_pemesan.regex' => 'Nomor HP harus berupa nomor Indonesia, contoh 081234567890.',
            'details.required' => 'Pilih minimal satu kamar.',
            'details.array' => 'Rincian kamar tidak valid.',
            'details.min' => 'Pilih minimal satu kamar.',
            'details.max' => 'Maksimal '.self::MAKS_BARIS.' kamar per pengajuan.',
            'details.*.id_kamar.required' => 'Kamar wajib dipilih.',
            'details.*.id_kamar.integer' => 'Kamar yang dipilih tidak valid.',
            'details.*.id_kamar.distinct' => 'Kamar yang sama tidak boleh dipilih dua kali.',
            'details.*.id_kamar.exists' => 'Kamar yang dipilih tidak tersedia.',
            'details.*.jenis_sewa.required' => 'Jenis sewa wajib dipilih.',
            'details.*.jenis_sewa.in' => 'Jenis sewa harus harian, mingguan, atau bulanan.',
            'details.*.tgl_checkin.required' => 'Tanggal check-in wajib diisi.',
            'details.*.tgl_checkin.date_format' => 'Tanggal check-in harus berformat YYYY-MM-DD.',
            'details.*.tgl_checkout.required' => 'Tanggal check-out wajib diisi.',
            'details.*.tgl_checkout.date_format' => 'Tanggal check-out harus berformat YYYY-MM-DD.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nama_pemesan' => 'nama pemesan',
            'email_pemesan' => 'email pemesan',
            'no_hp_pemesan' => 'nomor HP pemesan',
            'details' => 'rincian kamar',
            'details.*.id_kamar' => 'kamar',
            'details.*.jenis_sewa' => 'jenis sewa',
            'details.*.tgl_checkin' => 'tanggal check-in',
            'details.*.tgl_checkout' => 'tanggal check-out',
        ];
    }
}
