<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email tautan aktivasi akun penghuni (NST-005).
 *
 * Dibuat saat akun penghuni dibuat (otomatis setelah persetujuan reservasi
 * atau dikirim ulang oleh Pengelola) dan dikirim secara sinkron setelah
 * transaksi pembuatan akun commit. Email tidak pernah memuat kata sandi.
 */
class AktivasiAkunMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $penerima,
        public string $tokenMentah,
        public int $masaBerlakuJam,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Aktivasi Akun Nestora');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.aktivasi-akun',
            with: [
                'nama' => $this->penerima->name,
                'tautan' => route('aktivasi.show', ['token' => $this->tokenMentah]),
                'masaBerlakuJam' => $this->masaBerlakuJam,
            ],
        );
    }
}
