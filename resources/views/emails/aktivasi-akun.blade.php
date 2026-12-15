<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Aktivasi Akun Nestora</title>
</head>
<body style="margin:0;padding:0;background-color:#f5f4f1;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1f2937;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f5f4f1;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:600px;background-color:#ffffff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;">
                    <tr>
                        <td style="padding:20px 28px;background-color:#1f2937;color:#ffffff;">
                            <span style="font-size:18px;font-weight:700;letter-spacing:0.04em;">NESTORA</span>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 16px;font-size:15px;line-height:1.6;">
                                Halo <strong>{{ $nama }}</strong>,
                            </p>
                            <p style="margin:0 0 16px;font-size:15px;line-height:1.6;">
                                Akun penghuni Anda di <strong>Nestora</strong> telah dibuat. Untuk mulai mengakses portal penghuni, silakan buat kata sandi Anda sendiri melalui tautan aktivasi berikut:
                            </p>
                            <p style="margin:24px 0;">
                                <a href="{{ $tautan }}"
                                   style="display:inline-block;padding:12px 22px;background-color:#2c5e4f;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:600;font-size:14px;">
                                    Aktifkan Akun &amp; Buat Kata Sandi
                                </a>
                            </p>
                            <p style="margin:0 0 12px;font-size:14px;line-height:1.6;color:#4b5563;">
                                Tautan aktivasi ini hanya berlaku satu kali dan kedaluwarsa dalam <strong>{{ $masaBerlakuJam }} jam</strong>.
                            </p>
                            <p style="margin:0 0 16px;font-size:13px;line-height:1.5;color:#6b7280;word-break:break-all;">
                                Jika tombol di atas tidak berfungsi, salin dan buka tautan berikut di peramban Anda:<br>
                                <a href="{{ $tautan }}" style="color:#2c5e4f;">{{ $tautan }}</a>
                            </p>
                            <hr style="border:none;border-top:1px solid #e5e7eb;margin:20px 0;">
                            <p style="margin:0;font-size:12px;line-height:1.5;color:#6b7280;">
                                Jangan bagikan tautan ini kepada siapa pun. Jika Anda tidak merasa mengajukan reservasi di Nestora, abaikan email ini.
                            </p>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
