<?php

namespace Tests\Feature;

use App\Enums\JenisSewa;
use App\Enums\MetodePembayaran;
use App\Enums\Role;
use App\Enums\StatusKamar;
use App\Enums\StatusPemesanan;
use App\Enums\StatusSewa;
use App\Enums\StatusTagihan;
use App\Enums\StatusTransaksiPembayaran;
use App\Enums\StatusUser;
use App\Models\DetailPemesanan;
use App\Models\Kamar;
use App\Models\Pembayaran;
use App\Models\Pemesanan;
use App\Models\Tagihan;
use App\Models\User;
use App\Support\LabelPembayaran;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fondasi pembayaran online (NST-010 Fase 0): enum, skema, model, label, dan
 * kompatibilitas agregasi pembayaran tunai/laporan.
 */
class PembayaranOnlineFase0Test extends TestCase
{
    use RefreshDatabase;

    private function buatTagihan(
        string $nominal = '1000000.00',
        string $noKamar = '901',
        string $jatuhTempo = '2026-12-20',
    ): Tagihan {
        $penghuni = User::factory()->create([
            'role' => Role::Penghuni,
            'status' => StatusUser::Aktif,
        ]);

        $kamar = new Kamar([
            'no_kamar' => $noKamar,
            'tipe' => 'Standard',
            'fasilitas' => 'Kasur, AC',
            'kapasitas' => 1,
            'harga_harian' => 100000,
            'harga_mingguan' => 600000,
            'harga_bulanan' => 1500000,
        ]);
        $kamar->status_kamar = StatusKamar::Terisi;
        $kamar->save();

        $pemesanan = new Pemesanan([
            'nama_pemesan' => $penghuni->name,
            'email_pemesan' => $penghuni->email,
            'no_hp_pemesan' => '081234567890',
        ]);
        $pemesanan->tgl_pemesanan = '2026-12-01';
        $pemesanan->status_pemesanan = StatusPemesanan::Disetujui;
        $pemesanan->total_harga = $nominal;
        $pemesanan->id_user = $penghuni->getKey();
        $pemesanan->save();

        $detail = new DetailPemesanan([
            'id_kamar' => $kamar->getKey(),
            'jenis_sewa' => JenisSewa::Bulanan->value,
            'tgl_checkin' => '2026-12-01',
            'tgl_checkout' => '2027-01-01',
        ]);
        $detail->id_pemesanan = $pemesanan->getKey();
        $detail->jumlah_periode = 1;
        $detail->harga_satuan = $nominal;
        $detail->subtotal = $nominal;
        $detail->status_sewa = StatusSewa::Aktif;
        $detail->save();

        return Tagihan::query()->create([
            'id_detail' => $detail->getKey(),
            'tgl_tagihan' => '2026-12-14',
            'periode_tagihan' => '2026-12-01',
            'nominal_tagihan' => $nominal,
            'jatuh_tempo' => $jatuhTempo,
            'status_tagihan' => StatusTagihan::BelumDibayar,
        ]);
    }

    // ------------------------------------------------------------- enum

    public function test_enum_metode_pembayaran_memiliki_tunai_dan_online(): void
    {
        $this->assertSame('tunai', MetodePembayaran::Tunai->value);
        $this->assertSame('online', MetodePembayaran::Online->value);
        $this->assertSame('Tunai', MetodePembayaran::Tunai->label());
        $this->assertSame('Online', MetodePembayaran::Online->label());
    }

    public function test_enum_status_transaksi_pembayaran_memiliki_seluruh_status_internal(): void
    {
        $this->assertSame('pending', StatusTransaksiPembayaran::Pending->value);
        $this->assertSame('berhasil', StatusTransaksiPembayaran::Berhasil->value);
        $this->assertSame('gagal', StatusTransaksiPembayaran::Gagal->value);
        $this->assertSame('kedaluwarsa', StatusTransaksiPembayaran::Kedaluwarsa->value);
        $this->assertSame('dibatalkan', StatusTransaksiPembayaran::Dibatalkan->value);
        $this->assertSame('perlu_ditinjau', StatusTransaksiPembayaran::PerluDitinjau->value);

        $this->assertSame('Menunggu Pembayaran', StatusTransaksiPembayaran::Pending->label());
        $this->assertSame('Berhasil', StatusTransaksiPembayaran::Berhasil->label());
        $this->assertSame('Gagal', StatusTransaksiPembayaran::Gagal->label());
        $this->assertSame('Kedaluwarsa', StatusTransaksiPembayaran::Kedaluwarsa->label());
        $this->assertSame('Dibatalkan', StatusTransaksiPembayaran::Dibatalkan->label());
        $this->assertSame('Perlu Ditinjau', StatusTransaksiPembayaran::PerluDitinjau->label());
    }

    // ------------------------------------------------------------ skema

    public function test_skema_pembayaran_mendukung_tgl_bayar_null_dan_metadata_midtrans(): void
    {
        $kolom = Schema::getColumnListing('pembayaran');

        $this->assertContains('status_midtrans', $kolom);
        $this->assertContains('midtrans_transaction_id', $kolom);
        $this->assertContains('payment_type', $kolom);
        $this->assertContains('fraud_status', $kolom);
    }

    public function test_pembayaran_online_pending_dapat_disimpan_tanpa_tanggal_bayar_dan_metadata_nullable(): void
    {
        $tagihan = $this->buatTagihan();

        $pembayaran = Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => null,
            'jumlah_bayar' => '1000000.00',
            'metode' => MetodePembayaran::Online,
            'bukti_bayar' => null,
            'status_transaksi' => StatusTransaksiPembayaran::Pending,
            'order_id' => 'NST-901-ORDER-001',
        ]);

        $segar = $pembayaran->fresh();

        $this->assertNull($segar->tgl_bayar);
        $this->assertSame(MetodePembayaran::Online, $segar->metode);
        $this->assertSame(StatusTransaksiPembayaran::Pending, $segar->status_transaksi);
        $this->assertNull($segar->status_midtrans);
        $this->assertNull($segar->midtrans_transaction_id);
        $this->assertNull($segar->payment_type);
        $this->assertNull($segar->fraud_status);
    }

    public function test_metadata_midtrans_dapat_diisi_dan_midtrans_transaction_id_unique(): void
    {
        $tagihan = $this->buatTagihan();

        $pembayaran = Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => null,
            'jumlah_bayar' => '1000000.00',
            'metode' => MetodePembayaran::Online,
            'status_transaksi' => StatusTransaksiPembayaran::Pending,
            'order_id' => 'NST-901-ORDER-002',
            'status_midtrans' => 'pending',
            'midtrans_transaction_id' => 'trx-midtrans-001',
            'payment_type' => 'bank_transfer',
            'fraud_status' => null,
        ]);

        $segar = $pembayaran->fresh();

        $this->assertSame('pending', $segar->status_midtrans);
        $this->assertSame('trx-midtrans-001', $segar->midtrans_transaction_id);
        $this->assertSame('bank_transfer', $segar->payment_type);
        $this->assertNull($segar->fraud_status);

        $this->expectException(QueryException::class);

        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => null,
            'jumlah_bayar' => '100.00',
            'metode' => MetodePembayaran::Online,
            'status_transaksi' => StatusTransaksiPembayaran::Pending,
            'order_id' => 'NST-901-ORDER-003',
            'midtrans_transaction_id' => 'trx-midtrans-001',
        ]);
    }

    public function test_dua_metadata_midtrans_null_dan_dua_order_id_tunai_null_tetap_diperbolehkan(): void
    {
        $tagihan = $this->buatTagihan();

        foreach (['tunai' => '500000.00', 'online' => '500000.00'] as $metode => $jumlah) {
            Pembayaran::query()->create([
                'id_tagihan' => $tagihan->getKey(),
                'tgl_bayar' => $metode === 'tunai' ? '2026-12-15' : null,
                'jumlah_bayar' => $jumlah,
                'metode' => $metode === 'tunai' ? MetodePembayaran::Tunai : MetodePembayaran::Online,
                'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
                'order_id' => null,
                'midtrans_transaction_id' => null,
            ]);
        }

        $this->assertSame(2, Pembayaran::query()->count());
    }

    // -------------------------------------------- kompatibilitas tunai

    public function test_pembayaran_tunai_lama_dapat_dibaca_dan_tetap_menghitung_total(): void
    {
        $tagihan = $this->buatTagihan();

        $tunai = Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-15',
            'jumlah_bayar' => '400000.00',
            'metode' => MetodePembayaran::Tunai,
            'bukti_bayar' => null,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => null,
        ]);

        $this->assertSame('2026-12-15', $tunai->fresh()->tgl_bayar->format('Y-m-d'));
        $this->assertNull($tunai->fresh()->status_midtrans);
        $this->assertNull($tunai->fresh()->midtrans_transaction_id);
        $this->assertSame('400000.00', $tagihan->fresh()->totalDibayar());
        $this->assertSame('600000.00', $tagihan->fresh()->sisaTagihan());
    }

    public function test_hanya_status_berhasil_yang_mengurangi_sisa_tagihan(): void
    {
        $tagihan = $this->buatTagihan('1000000.00');

        Pembayaran::query()->create([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-15',
            'jumlah_bayar' => '400000.00',
            'metode' => MetodePembayaran::Tunai,
            'status_transaksi' => StatusTransaksiPembayaran::Berhasil,
            'order_id' => null,
        ]);

        foreach ([
            StatusTransaksiPembayaran::Pending,
            StatusTransaksiPembayaran::Gagal,
            StatusTransaksiPembayaran::Kedaluwarsa,
            StatusTransaksiPembayaran::Dibatalkan,
            StatusTransaksiPembayaran::PerluDitinjau,
        ] as $status) {
            Pembayaran::query()->create([
                'id_tagihan' => $tagihan->getKey(),
                'tgl_bayar' => null,
                'jumlah_bayar' => '100000.00',
                'metode' => MetodePembayaran::Online,
                'status_transaksi' => $status,
                'order_id' => 'NST-901-'.$status->value,
            ]);
        }

        $segar = $tagihan->fresh();

        $this->assertSame('400000.00', $segar->totalDibayar());
        $this->assertSame('600000.00', $segar->sisaTagihan());
        $this->assertFalse($segar->sudahLunas());
    }

    // ------------------------------------------------------------ label

    public function test_label_pembayaran_menggunakan_label_internal_untuk_semua_metode_dan_status(): void
    {
        $tagihan = $this->buatTagihan();

        $cases = [
            [MetodePembayaran::Tunai->value, StatusTransaksiPembayaran::Berhasil->value, 'Tunai', 'Berhasil'],
            [MetodePembayaran::Online->value, StatusTransaksiPembayaran::Pending->value, 'Online', 'Menunggu Pembayaran'],
            [MetodePembayaran::Online->value, StatusTransaksiPembayaran::Gagal->value, 'Online', 'Gagal'],
            [MetodePembayaran::Online->value, StatusTransaksiPembayaran::Kedaluwarsa->value, 'Online', 'Kedaluwarsa'],
            [MetodePembayaran::Online->value, StatusTransaksiPembayaran::Dibatalkan->value, 'Online', 'Dibatalkan'],
            [MetodePembayaran::Online->value, StatusTransaksiPembayaran::PerluDitinjau->value, 'Online', 'Perlu Ditinjau'],
        ];

        foreach ($cases as $idx => [$metode, $status, $labelMetode, $labelStatus]) {
            $pembayaran = Pembayaran::query()->create([
                'id_tagihan' => $tagihan->getKey(),
                'tgl_bayar' => null,
                'jumlah_bayar' => '100.00',
                'metode' => $metode,
                'status_transaksi' => $status,
                'order_id' => 'NST-901-LABEL-'.$idx,
            ]);

            $this->assertSame($labelMetode, LabelPembayaran::metode($pembayaran));
            $this->assertSame($labelStatus, LabelPembayaran::statusTransaksi($pembayaran));
        }
    }

    public function test_label_legacy_tidak_dikenal_tetap_aman_tanpa_value_error(): void
    {
        $tagihan = $this->buatTagihan();

        DB::table('pembayaran')->insert([
            'id_tagihan' => $tagihan->getKey(),
            'tgl_bayar' => '2026-12-12',
            'jumlah_bayar' => '100000.00',
            'metode' => 'transfer_bank',
            'bukti_bayar' => null,
            'status_transaksi' => 'status_tidak_dikenal',
            'order_id' => 'NST-901-LEGACY',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $pembayaran = Pembayaran::query()->firstOrFail();

        $this->assertSame('Transfer Bank', LabelPembayaran::metode($pembayaran));
        $this->assertSame('Status Tidak Dikenal', LabelPembayaran::statusTransaksi($pembayaran));
        $this->assertSame('0.00', $tagihan->fresh()->totalDibayar());
    }
}
