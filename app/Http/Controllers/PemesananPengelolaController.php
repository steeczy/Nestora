<?php

namespace App\Http\Controllers;

use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusSewa;
use App\Http\Requests\TolakPemesananRequest;
use App\Models\Kamar;
use App\Models\Pemesanan;
use App\Services\AktivasiAkunService;
use App\Services\NotifikasiService;
use App\Services\PemesananService;
use App\Services\PendaftaranPenghuniService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Pemeriksaan dan keputusan pengajuan pemesanan oleh Pengelola Kost (NST-005).
 *
 * FR-04e: melihat dan memeriksa pengajuan.
 * FR-04f/g: menyetujui atau menolak, lalu memperbarui statusnya.
 * FR-04h: disetujui → kamar Dipesan; ditolak → status kamar tidak berubah.
 * FR-04i: hasil keputusan disampaikan manual oleh Pengelola (tautan WhatsApp,
 * bukan pengiriman otomatis — integrasi API belum ada pada tahap ini).
 *
 * NST-005: persetujuan juga membuat akun penghuni otomatis dan mengirim email
 * aktivasi setelah transaksi commit.
 */
class PemesananPengelolaController extends Controller
{
    public function __construct(
        private readonly PemesananService $pemesananService,
        private readonly AktivasiAkunService $aktivasiAkunService,
        private readonly NotifikasiService $notifikasiService,
        private readonly PendaftaranPenghuniService $pendaftaranPenghuniService,
    ) {}

    /**
     * Daftar pengajuan. Default menampilkan status Menunggu.
     */
    public function index(Request $request): View
    {
        $status = $this->statusTerpilih($request);

        $daftar = Pemesanan::query()
            ->withCount('detail')
            ->when($status !== null, fn ($query) => $query->where('status_pemesanan', $status))
            ->orderByDesc('tgl_pemesanan')
            ->orderByDesc('id_pemesanan')
            ->paginate(15)
            ->withQueryString();

        $ringkasan = [];
        foreach (StatusPemesanan::cases() as $case) {
            $ringkasan[$case->value] = Pemesanan::query()
                ->where('status_pemesanan', $case)
                ->count();
        }

        return view('pengelola.pemesanan.index', [
            'daftar' => $daftar,
            'status' => $status,
            'ringkasan' => $ringkasan,
        ]);
    }

    public function show(Request $request, Pemesanan $pemesanan): View
    {
        $pemesanan->load('detail.kamar', 'user');

        return view('pengelola.pemesanan.show', [
            'pemesanan' => $pemesanan,
            'tautanWhatsapp' => $this->tautanWhatsapp($pemesanan),
            // Hasil pengiriman email aktivasi, hanya ditampilkan sekali setelah aksi.
            'emailAktivasi' => $request->session()->get('email_aktivasi'),
            'peringatanAkun' => $request->session()->get('peringatan_akun'),
        ]);
    }

    /**
     * Kirim ulang tautan aktivasi untuk akun penghuni yang belum aktif (NST-005).
     *
     * Akun tidak dibuat ulang; hanya token yang diterbitkan ulang. Bila pengajuan
     * disetujui tetapi akun belum ada (email sempat terpakai atau gagal), alur
     * pendaftaran otomatis dicoba lagi.
     */
    public function buatAkun(Pemesanan $pemesanan): RedirectResponse
    {
        $pemesanan->loadMissing('user');

        // Endpoint ini hanya untuk pengajuan Disetujui; jangan bergantung pada
        // kondisi tombol di Blade.
        if ($pemesanan->status_pemesanan !== StatusPemesanan::Disetujui) {
            return redirect()
                ->route('pengelola.pemesanan.show', $pemesanan)
                ->with('error', 'Tautan aktivasi hanya dapat dikirim untuk pengajuan yang sudah disetujui.');
        }

        if ($pemesanan->id_user === null) {
            return $this->daftarkanAkunOtomatis($pemesanan);
        }

        try {
            $token = $this->aktivasiAkunService->terbitkanUlang($pemesanan->user);
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.pemesanan.show', $pemesanan)
                ->with('error', $e->getMessage());
        }

        $email = $pemesanan->user->email;
        $terkirim = $this->pendaftaranPenghuniService->kirimEmailAktivasi($pemesanan, $pemesanan->user, $token);

        $redirect = redirect()
            ->route('pengelola.pemesanan.show', $pemesanan)
            ->with('email_aktivasi', ['terkirim' => $terkirim, 'email' => $email]);

        $pesan = "Tautan aktivasi baru untuk pengajuan #{$pemesanan->getKey()} diterbitkan. "
            .'Tautan sebelumnya tidak berlaku lagi.';

        return $terkirim
            ? $redirect->with('status', $pesan." Email aktivasi dikirim ke {$email}.")
            : $redirect->with('error', $pesan." Email aktivasi gagal dikirim ke {$email}. "
                .'Gunakan tombol Kirim Ulang Email Aktivasi.');
    }

    /**
     * Jalankan pendaftaran otomatis lalu siapkan pesan untuk Pengelola.
     */
    private function daftarkanAkunOtomatis(Pemesanan $pemesanan): RedirectResponse
    {
        $hasil = $this->pendaftaranPenghuniService->daftarkanSetelahDisetujui($pemesanan);

        $redirect = redirect()->route('pengelola.pemesanan.show', $pemesanan);

        if ($hasil['status'] === PendaftaranPenghuniService::STATUS_GAGAL) {
            return $redirect->with('error', $hasil['pesan'] ?? 'Akun penghuni gagal dibuat otomatis.');
        }

        if ($hasil['status'] === PendaftaranPenghuniService::STATUS_EMAIL_TERPAKAI) {
            return $redirect->with('error', $hasil['pesan']);
        }

        if ($hasil['status'] === PendaftaranPenghuniService::STATUS_TERHUBUNG) {
            return $redirect->with('status', 'Pengajuan ini sudah terhubung dengan akun penghuni.');
        }

        $email = $pemesanan->fresh()->user?->email ?? $pemesanan->email_pemesan;
        $pesan = "Akun penghuni untuk pengajuan #{$pemesanan->getKey()} dibuat.";

        $redirect = $redirect->with('email_aktivasi', [
            'terkirim' => $hasil['email_terkirim'],
            'email' => $email,
        ]);

        return $hasil['email_terkirim']
            ? $redirect->with('status', $pesan." Email aktivasi dikirim ke {$email}.")
            : $redirect->with('error', $pesan." Email aktivasi gagal dikirim ke {$email}. "
                .'Gunakan tombol Kirim Ulang Email Aktivasi.');
    }

    /**
     * Setujui pengajuan: seluruh kamar menjadi Dipesan, seluruh detail menjadi
     * Dipesan, dan status pemesanan menjadi Disetujui — atomik.
     */
    public function setujui(Pemesanan $pemesanan): RedirectResponse
    {
        try {
            DB::transaction(function () use ($pemesanan): void {
                $terkunci = Pemesanan::query()
                    ->whereKey($pemesanan->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $terkunci->bolehDiputuskan()) {
                    throw new DomainException('Pengajuan ini sudah diputuskan sebelumnya.');
                }

                $detail = $terkunci->detail()->get();

                if ($detail->isEmpty()) {
                    throw new DomainException('Pengajuan tidak memiliki rincian kamar.');
                }

                $idKamar = $detail->pluck('id_kamar')->unique()->sort()->values();

                if ($idKamar->contains(null)) {
                    throw new DomainException('Ada rincian kamar tanpa kamar yang valid.');
                }

                // Kunci semua kamar dalam urutan primary key yang konsisten agar dua
                // persetujuan bersamaan tidak saling mengunci dengan urutan berbeda.
                $kamarTerkunci = Kamar::query()
                    ->whereIn('id_kamar', $idKamar->all())
                    ->orderBy('id_kamar')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('id_kamar');

                if ($kamarTerkunci->count() !== $idKamar->count()) {
                    throw new DomainException('Sebagian kamar pada pengajuan ini tidak ditemukan.');
                }

                foreach ($detail as $rincian) {
                    // Pemesanan ini sendiri dikecualikan; pengajuan lain tetap memblokir.
                    $this->pemesananService->pastikanKamarTersedia(
                        $kamarTerkunci->get($rincian->id_kamar),
                        $rincian->tgl_checkin,
                        $rincian->tgl_checkout,
                        $terkunci->getKey(),
                    );
                }

                $terkunci->status_pemesanan = StatusPemesanan::Disetujui;
                $terkunci->alasan_penolakan = null;
                $terkunci->save();

                foreach ($detail as $rincian) {
                    $rincian->status_sewa = StatusSewa::Dipesan;
                    $rincian->save();
                }

                foreach ($kamarTerkunci as $kamar) {
                    $kamar->status_kamar = StatusKamar::Dipesan;
                    $kamar->save();
                }

                $this->notifikasiService->kirimHasilReservasi($terkunci);
            });
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.pemesanan.show', $pemesanan)
                ->with('error', 'Pengajuan tidak dapat disetujui: '.$e->getMessage());
        }

        // Akun penghuni dibuat otomatis setelah persetujuan commit; kegagalan
        // email hanya dilaporkan dan tidak membatalkan persetujuan.
        $hasilAkun = $this->pendaftaranPenghuniService->daftarkanSetelahDisetujui($pemesanan->refresh());

        $redirect = redirect()
            ->route('pengelola.pemesanan.show', $pemesanan)
            ->with('status', "Pengajuan #{$pemesanan->getKey()} disetujui. Kamar terkait kini berstatus Dipesan.");

        return match ($hasilAkun['status']) {
            PendaftaranPenghuniService::STATUS_DIBUAT => $redirect
                ->with('email_aktivasi', [
                    'terkirim' => $hasilAkun['email_terkirim'],
                    'email' => $pemesanan->fresh()->user?->email ?? $pemesanan->email_pemesan,
                ])
                ->with('status_akun', $hasilAkun['email_terkirim']
                    ? 'Akun penghuni dibuat dan email aktivasi dikirim.'
                    : 'Akun penghuni dibuat, tetapi email aktivasi gagal dikirim. Gunakan tombol Kirim Ulang Email Aktivasi.'),
            PendaftaranPenghuniService::STATUS_EMAIL_TERPAKAI => $redirect
                ->with('peringatan_akun', 'Akun tidak dibuat otomatis: '.$hasilAkun['pesan']),
            PendaftaranPenghuniService::STATUS_GAGAL => $redirect
                ->with('peringatan_akun', $hasilAkun['pesan']),
            default => $redirect,
        };
    }

    /**
     * Tolak pengajuan: status dan alasan disimpan, kamar serta status sewa tidak berubah.
     */
    public function tolak(TolakPemesananRequest $request, Pemesanan $pemesanan): RedirectResponse
    {
        try {
            DB::transaction(function () use ($request, $pemesanan): void {
                $terkunci = Pemesanan::query()
                    ->whereKey($pemesanan->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $terkunci->bolehDiputuskan()) {
                    throw new DomainException('Pengajuan ini sudah diputuskan sebelumnya.');
                }

                // Status kamar dan status sewa sengaja tidak disentuh (FR-04h).
                $terkunci->status_pemesanan = StatusPemesanan::Ditolak;
                $terkunci->alasan_penolakan = $request->validated('alasan_penolakan');
                $terkunci->save();

                $this->notifikasiService->kirimHasilReservasi($terkunci);
            });
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.pemesanan.show', $pemesanan)
                ->with('error', $e->getMessage());
        }

        return redirect()
            ->route('pengelola.pemesanan.show', $pemesanan)
            ->with('status', "Pengajuan #{$pemesanan->getKey()} ditolak.");
    }

    /**
     * Status filter dari query string; hanya nilai enum yang dikenal diterima.
     */
    private function statusTerpilih(Request $request): ?StatusPemesanan
    {
        $nilai = $request->query('status');

        if ($nilai === 'semua') {
            return null;
        }

        if (is_string($nilai) && $nilai !== '') {
            return StatusPemesanan::tryFrom($nilai) ?? StatusPemesanan::Menunggu;
        }

        return StatusPemesanan::Menunggu;
    }

    /**
     * Tautan wa.me untuk pengiriman manual hasil keputusan (FR-04i).
     *
     * Mengembalikan null bila nomor tidak dapat dinormalisasi dengan aman.
     */
    private function tautanWhatsapp(Pemesanan $pemesanan): ?string
    {
        $nomor = $this->normalisasiNomor($pemesanan->no_hp_pemesan);

        if ($nomor === null) {
            return null;
        }

        $pesan = match ($pemesanan->status_pemesanan) {
            StatusPemesanan::Disetujui => $this->pesanDisetujui($pemesanan),
            StatusPemesanan::Ditolak => $this->pesanDitolak($pemesanan),
            StatusPemesanan::Menunggu => null,
        };

        if ($pesan === null) {
            return null;
        }

        return 'https://wa.me/'.$nomor.'?text='.rawurlencode($pesan);
    }

    /**
     * Ubah nomor 08... menjadi 62... sesuai format internasional WhatsApp.
     */
    private function normalisasiNomor(?string $nomor): ?string
    {
        if ($nomor === null) {
            return null;
        }

        $digit = preg_replace('/\D+/', '', $nomor) ?? '';

        if (str_starts_with($digit, '62')) {
            $hasil = $digit;
        } elseif (str_starts_with($digit, '0')) {
            $hasil = '62'.substr($digit, 1);
        } else {
            return null;
        }

        // Panjang wajar nomor Indonesia: 62 + 9..13 digit.
        return strlen($hasil) >= 11 && strlen($hasil) <= 15 ? $hasil : null;
    }

    private function pesanDisetujui(Pemesanan $pemesanan): string
    {
        $baris = $pemesanan->detail
            ->map(fn ($rincian): string => "Kamar {$rincian->kamar->no_kamar} ({$rincian->jenis_sewa->label()}, "
                .$rincian->tgl_checkin->format('d/m/Y').' - '.$rincian->tgl_checkout->format('d/m/Y').')')
            ->implode('; ');

        return "Halo {$pemesanan->nama_pemesan}, pengajuan pemesanan #{$pemesanan->getKey()} di Nestora telah DISETUJUI. "
            ."Rincian: {$baris}. Total: ".Kamar::formatRupiah($pemesanan->total_harga).'. '
            .'Silakan tunggu informasi berikutnya dari Pengelola Kost.';
    }

    private function pesanDitolak(Pemesanan $pemesanan): string
    {
        return "Halo {$pemesanan->nama_pemesan}, pengajuan pemesanan #{$pemesanan->getKey()} di Nestora DITOLAK. "
            .'Alasan: '.($pemesanan->alasan_penolakan ?? '-').'. '
            .'Silakan hubungi Pengelola Kost untuk informasi lebih lanjut.';
    }
}
