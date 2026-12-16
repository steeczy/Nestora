<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Enums\StatusUser;
use App\Http\Requests\StorePenghuniRequest;
use App\Http\Requests\UpdatePenghuniRequest;
use App\Mail\AktivasiAkunMail;
use App\Models\User;
use App\Services\AktivasiAkunService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Throwable;

/**
 * Pengelolaan data penghuni oleh Pengelola Kost (NST-002, FR-02).
 *
 * Sumber data adalah tabel users dengan role Penghuni. Akun Pengelola tidak
 * pernah dilayani route ini dan menghasilkan 404.
 */
class PenghuniController extends Controller
{
    public function __construct(
        private readonly AktivasiAkunService $aktivasiAkunService,
    ) {}

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = $this->statusTerpilih($request);

        $daftar = User::query()
            ->where('role', Role::Penghuni)
            ->withExists('pemesanan')
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->when($q !== '', function ($query) use ($q): void {
                $query->where(function ($sub) use ($q): void {
                    $sub->where('name', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")
                        ->orWhere('no_hp', 'like', "%{$q}%");
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $ringkasan = [];
        foreach (StatusUser::cases() as $case) {
            $ringkasan[$case->value] = User::query()
                ->where('role', Role::Penghuni)
                ->where('status', $case)
                ->count();
        }

        return view('pengelola.penghuni.index', [
            'daftar' => $daftar,
            'ringkasan' => $ringkasan,
            'q' => $q,
            'status' => $status,
        ]);
    }

    public function create(): View
    {
        return view('pengelola.penghuni.create');
    }

    /**
     * Tambahkan penghuni manual sebagai akun Menunggu Aktivasi lalu kirim
     * email aktivasi memakai mekanisme NST-005. Akun tidak dihubungkan
     * otomatis ke pemesanan mana pun.
     */
    public function store(StorePenghuniRequest $request): RedirectResponse
    {
        $data = $request->validated();

        try {
            $hasil = $this->aktivasiAkunService->buatAkunManual(
                $data['name'],
                $data['email'],
                $data['no_hp'],
            );
        } catch (DomainException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $user = $hasil['user'];
        $token = $hasil['token'];
        $terkirim = $this->kirimEmailAktivasi($user, $token);
        $email = $user->email;

        $redirect = redirect()
            ->route('pengelola.penghuni.show', $user)
            ->with('email_aktivasi', ['terkirim' => $terkirim, 'email' => $email]);

        return $terkirim
            ? $redirect->with('status', "Penghuni {$user->name} berhasil ditambahkan. Email aktivasi dikirim ke {$email}.")
            : $redirect->with('error', "Penghuni {$user->name} berhasil ditambahkan, tetapi email aktivasi gagal dikirim ke {$email}. "
                .'Akun tersimpan dengan status Menunggu Aktivasi. Gunakan tombol Kirim Ulang Email Aktivasi.');
    }

    public function show(Request $request, User $penghuni): View
    {
        $this->pastikanPenghuni($penghuni);

        $penghuni->load([
            'pemesanan' => fn ($query) => $query
                ->orderByDesc('tgl_pemesanan')
                ->orderByDesc('id_pemesanan'),
            'pemesanan.detail.kamar',
            'pemesanan.detail.tagihan' => fn ($query) => $query
                ->orderBy('periode_tagihan')
                ->orderBy('id_tagihan'),
        ]);

        return view('pengelola.penghuni.show', [
            'penghuni' => $penghuni,
            'emailAktivasi' => $request->session()->get('email_aktivasi'),
        ]);
    }

    public function edit(User $penghuni): View
    {
        $this->pastikanPenghuni($penghuni);

        return view('pengelola.penghuni.edit', compact('penghuni'));
    }

    public function update(UpdatePenghuniRequest $request, User $penghuni): RedirectResponse
    {
        $this->pastikanPenghuni($penghuni);

        $data = $request->validated();

        $penghuni->name = $data['name'];
        $penghuni->email = $data['email'];
        $penghuni->no_hp = $data['no_hp'];

        try {
            $penghuni->save();
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors([
                'email' => 'Email sudah digunakan oleh akun lain.',
            ]);
        }

        return redirect()
            ->route('pengelola.penghuni.show', $penghuni)
            ->with('status', "Data penghuni {$penghuni->name} berhasil diperbarui.");
    }

    public function destroy(User $penghuni): RedirectResponse
    {
        $this->pastikanPenghuni($penghuni);
        $nama = $penghuni->name;

        try {
            $alasan = DB::transaction(function () use ($penghuni): ?string {
                $terkunci = User::query()
                    ->whereKey($penghuni->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $alasan = $terkunci->alasanTidakDapatDihapus();

                if ($alasan !== null) {
                    return $alasan;
                }

                $terkunci->delete();

                return null;
            });
        } catch (QueryException $e) {
            if (! $this->adalahPelanggaranForeignKey($e)) {
                throw $e;
            }

            return redirect()
                ->route('pengelola.penghuni.index')
                ->with('error', "Penghuni {$nama} memiliki data terkait dan tidak dapat dihapus.");
        }

        if ($alasan !== null) {
            return redirect()
                ->route('pengelola.penghuni.index')
                ->with('error', $alasan);
        }

        return redirect()
            ->route('pengelola.penghuni.index')
            ->with('status', "Penghuni {$nama} berhasil dihapus.");
    }

    /**
     * Kirim ulang email aktivasi untuk akun yang masih Menunggu Aktivasi.
     */
    public function kirimUlangAktivasi(User $penghuni): RedirectResponse
    {
        $this->pastikanPenghuni($penghuni);

        try {
            $token = $this->aktivasiAkunService->terbitkanUlang($penghuni);
        } catch (DomainException $e) {
            return redirect()
                ->route('pengelola.penghuni.show', $penghuni)
                ->with('error', $e->getMessage());
        }

        $terkirim = $this->kirimEmailAktivasi($penghuni, $token);
        $email = $penghuni->email;

        $redirect = redirect()
            ->route('pengelola.penghuni.show', $penghuni)
            ->with('email_aktivasi', ['terkirim' => $terkirim, 'email' => $email]);

        return $terkirim
            ? $redirect->with('status', "Tautan aktivasi baru untuk {$penghuni->name} diterbitkan. "
                ."Tautan sebelumnya tidak berlaku lagi. Email aktivasi dikirim ke {$email}.")
            : $redirect->with('error', "Email aktivasi gagal dikirim ke {$email}. "
                .'Akun tetap berstatus Menunggu Aktivasi. Silakan coba kirim ulang.');
    }

    private function pastikanPenghuni(User $user): void
    {
        abort_unless($user->role === Role::Penghuni, 404);
    }

    private function statusTerpilih(Request $request): ?StatusUser
    {
        $nilai = $request->query('status');

        if (is_string($nilai) && $nilai !== '') {
            return StatusUser::tryFrom($nilai);
        }

        return null;
    }

    /**
     * Kirim email aktivasi secara sinkron setelah data akun tersimpan.
     * Kegagalan SMTP tidak membatalkan akun; hanya id_user dan kelas exception
     * yang dicatat tanpa token tautan.
     */
    private function kirimEmailAktivasi(User $user, string $token): bool
    {
        try {
            Mail::to($user->email)
                ->send(new AktivasiAkunMail(
                    $user,
                    $token,
                    AktivasiAkunService::MASA_BERLAKU_JAM,
                ));

            return true;
        } catch (Throwable $e) {
            Log::warning('Email aktivasi gagal dikirim.', [
                'id_user' => $user->getKey(),
                'exception' => $e::class,
            ]);

            return false;
        }
    }

    /**
     * Klasifikasi sempit pelanggaran foreign key sebagai perlindungan terakhir.
     */
    private function adalahPelanggaranForeignKey(QueryException $e): bool
    {
        if (($e->errorInfo[0] ?? null) !== '23000') {
            return false;
        }

        $driverCode = $e->errorInfo[1] ?? null;

        if (in_array($driverCode, [1451, 19], true)) {
            return true;
        }

        return str_contains($e->getMessage(), 'FOREIGN KEY constraint failed');
    }
}
