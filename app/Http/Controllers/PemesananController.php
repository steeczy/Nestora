<?php

namespace App\Http\Controllers;

use App\Enums\JenisSewa;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Http\Requests\StorePemesananRequest;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Services\NotifikasiService;
use App\Services\PemesananService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Penerimaan pengajuan pemesanan oleh Calon Penghuni (NST-004, FR-04b–d).
 *
 * Tidak memerlukan autentikasi. Seluruh nominal, durasi, dan status ditentukan
 * server; input pengguna hanya dipakai untuk identitas pemesan, daftar kamar,
 * jenis sewa, dan rentang tanggal tiap baris.
 */
class PemesananController extends Controller
{
    /**
     * Kunci sesi yang menandai pemesanan terakhir dibuat pada sesi ini.
     * Halaman konfirmasi hanya dibuka untuk nomor tersebut, sehingga nomor
     * pemesanan berurutan tidak bisa dipakai menebak data orang lain.
     */
    public const SESI_TERAKHIR = 'pemesanan_terakhir';

    public function __construct(
        private readonly PemesananService $pemesananService,
        private readonly NotifikasiService $notifikasiService,
    ) {}

    /**
     * Tampilkan formulir pemesanan. Kamar dari URL menjadi baris pertama.
     */
    public function create(Kamar $kamar): View|RedirectResponse
    {
        // Kamar yang sedang dihuni tidak boleh ditawarkan sama sekali.
        if ($kamar->status_kamar === StatusKamar::Terisi) {
            return redirect()
                ->route('beranda')
                ->with('error', "Kamar {$kamar->no_kamar} sedang terisi dan tidak dapat dipesan.");
        }

        // Dipesan sengaja tetap ditawarkan: bentrok tanggal diperiksa Service.
        $kamarPilihan = Kamar::query()
            ->where('status_kamar', '!=', StatusKamar::Terisi)
            ->orderBy('no_kamar')
            ->get();

        return view('publik.pemesanan.create', [
            'kamar' => $kamar,
            'kamarPilihan' => $kamarPilihan,
            'tarifPerKamar' => $this->tarifPerKamar($kamarPilihan),
        ]);
    }

    public function store(StorePemesananRequest $request): RedirectResponse
    {
        $data = $request->validated();

        // DomainException dari Service berarti kegagalan aturan bisnis (tanggal,
        // tarif, atau jadwal bentrok), bukan kesalahan server. Diubah menjadi
        // ValidationException agar muncul sebagai pesan validasi, bukan error 500.
        try {
            $pemesanan = DB::transaction(function () use ($data): Pemesanan {
                $baru = $this->simpanPemesanan($data);
                $this->notifikasiService->kirimPengajuanReservasi($baru);

                return $baru;
            });
        } catch (DomainException $e) {
            throw ValidationException::withMessages(['pemesanan' => $e->getMessage()]);
        }

        // Pengajuan publik belum punya akun; pengaitan akun terjadi pada tahap
        // persetujuan/pembuatan akun (AD11), bukan di sini.
        $request->session()->put(self::SESI_TERAKHIR, $pemesanan->getKey());

        return redirect()->route('pemesanan.konfirmasi', $pemesanan);
    }

    /**
     * Halaman konfirmasi setelah pengajuan berhasil.
     */
    public function konfirmasi(Request $request, Pemesanan $pemesanan): View
    {
        abort_unless(
            $request->session()->get(self::SESI_TERAKHIR) === $pemesanan->getKey(),
            404
        );

        return view('publik.pemesanan.konfirmasi', [
            'pemesanan' => $pemesanan->load('detail.kamar'),
        ]);
    }

    /**
     * Peta tarif per kamar untuk membatasi pilihan jenis sewa di sisi klien.
     * Hanya jenis sewa dengan tarif terisi dan bernilai positif yang masuk.
     *
     * @param  Collection<int, Kamar>  $kamarPilihan
     * @return array<int, array<string, array{label: string, harga: string}>>
     */
    private function tarifPerKamar(Collection $kamarPilihan): array
    {
        $peta = [];

        foreach ($kamarPilihan as $kamar) {
            foreach (JenisSewa::cases() as $jenis) {
                $tarif = $kamar->{$jenis->kolomTarif()};

                if ($tarif === null || (float) $tarif <= 0) {
                    continue;
                }

                $peta[$kamar->getKey()][$jenis->value] = [
                    'label' => $jenis->label(),
                    'harga' => Kamar::formatRupiah($tarif),
                ];
            }
        }

        return $peta;
    }

    /**
     * Seluruh langkah tulis berjalan di dalam satu transaksi: bila satu detail
     * gagal, tidak ada Pemesanan maupun DetailPemesanan yang tertinggal.
     *
     * @param  array<string, mixed>  $data
     */
    private function simpanPemesanan(array $data): Pemesanan
    {
        /** @var array<int, array<string, mixed>> $baris */
        $baris = $data['details'];

        $idKamar = array_map(static fn (array $rincian): int => (int) $rincian['id_kamar'], $baris);
        $idUnik = array_values(array_unique($idKamar));

        // Pengaman tambahan di sisi server bila validasi distinct terlewati.
        if (count($idUnik) !== count($idKamar)) {
            throw new DomainException('Kamar yang sama tidak boleh dipilih dua kali dalam satu pengajuan.');
        }

        sort($idUnik);

        // Kunci seluruh kamar dalam urutan primary key yang konsisten agar dua
        // pengajuan bersamaan tidak saling mengunci dengan urutan berbeda.
        $kamarTerkunci = Kamar::query()
            ->whereIn('id_kamar', $idUnik)
            ->orderBy('id_kamar')
            ->lockForUpdate()
            ->get()
            ->keyBy('id_kamar');

        if ($kamarTerkunci->count() !== count($idUnik)) {
            throw new DomainException('Salah satu kamar yang dipilih tidak tersedia.');
        }

        $rincianTerhitung = [];
        $subtotal = [];

        foreach ($baris as $rincian) {
            $kamar = $kamarTerkunci->get((int) $rincian['id_kamar']);

            // Service memvalidasi tanggal & tarif, menghitung periode & harga,
            // lalu menolak bila kamar Terisi atau jadwalnya bertabrakan.
            $hitung = $this->pemesananService->hitungRincianSewa(
                $kamar,
                $rincian['jenis_sewa'],
                $rincian['tgl_checkin'],
                $rincian['tgl_checkout'],
            );

            $this->pemesananService->pastikanKamarTersedia(
                $kamar,
                $hitung['tgl_checkin'],
                $hitung['tgl_checkout'],
            );

            $rincianTerhitung[] = ['kamar' => $kamar] + $hitung;
            $subtotal[] = $hitung['subtotal'];
        }

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $data['nama_pemesan'],
            'email_pemesan' => $data['email_pemesan'],
            'no_hp_pemesan' => $data['no_hp_pemesan'],
        ]);

        // Pengajuan publik selalu tanpa akun, meskipun pemohon sedang login.
        $pemesanan->id_user = null;
        $pemesanan->tgl_pemesanan = CarbonImmutable::now(PemesananService::ZONA_WAKTU)->toDateString();
        $pemesanan->status_pemesanan = StatusPemesanan::Menunggu;
        $pemesanan->total_harga = $this->pemesananService->hitungTotal($subtotal);
        $pemesanan->alasan_penolakan = null;
        $pemesanan->save();

        foreach ($rincianTerhitung as $rincian) {
            // Relasi mengisi id_pemesanan otomatis. Jumlah periode, harga satuan,
            // dan subtotal berasal dari Service, bukan dari input pengguna.
            $detail = $pemesanan->detail()->make([
                'id_kamar' => $rincian['kamar']->getKey(),
                'jenis_sewa' => $rincian['jenis_sewa'],
                'tgl_checkin' => $rincian['tgl_checkin'],
                'tgl_checkout' => $rincian['tgl_checkout'],
            ]);

            $detail->jumlah_periode = $rincian['jumlah_periode'];
            $detail->harga_satuan = $rincian['harga_satuan'];
            $detail->subtotal = $rincian['subtotal'];
            // Pengajuan masih Menunggu: belum ada masa sewa.
            $detail->status_sewa = null;
            $detail->save();
        }

        return $pemesanan;
    }
}
