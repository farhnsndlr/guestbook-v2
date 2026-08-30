@extends('emails.layout')

@section('title', 'Password Akun Anda Berhasil Diperbarui — Portal Layanan Ditdaya')

@section('content')
<h1 style="margin: 0 0 16px 0; font-size: 20px; font-weight: 700; color: #0f172a; line-height: 1.3;">
    Kata Sandi Akun Berhasil Diperbarui
</h1>

<p style="margin: 0 0 16px 0; font-size: 15px; line-height: 1.6; color: #334155;">
    Halo <strong>{{ $user->name ?? 'Pengguna' }}</strong>,
</p>

<p style="margin: 0 0 20px 0; font-size: 15px; line-height: 1.6; color: #334155;">
    Kami menginformasikan bahwa kata sandi (password) untuk akun Anda pada <strong>Portal Layanan Ditdaya</strong>, Kementerian Pendidikan Tinggi, Sains, dan Teknologi telah berhasil diubah.
</p>

<!-- Information Summary Box -->
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 24px;">
    <tr>
        <td style="padding: 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td style="padding: 4px 0; font-size: 13px; color: #64748b; width: 140px; vertical-align: top;">
                        Akun Email
                    </td>
                    <td style="padding: 4px 0; font-size: 13px; font-weight: 600; color: #0f172a; vertical-align: top;">
                        {{ $user->email }}
                    </td>
                </tr>
                <tr>
                    <td style="padding: 4px 0; font-size: 13px; color: #64748b; vertical-align: top;">
                        Waktu Perubahan
                    </td>
                    <td style="padding: 4px 0; font-size: 13px; font-weight: 600; color: #0f172a; vertical-align: top;">
                        {{ $changedAt }}
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>

<!-- Security Warning Box -->
<div style="background-color: #fef2f2; border-left: 3px solid #ef4444; padding: 14px 16px; border-radius: 4px; font-size: 13px; line-height: 1.5; color: #991b1b; margin-bottom: 24px;">
    <strong>Pemberitahuan Keamanan:</strong> Jika Anda tidak melakukan perubahan kata sandi ini, segera hubungi Administrator Layanan kami untuk mengamankan akun Anda.
</div>

<p style="margin: 0 0 24px 0; font-size: 15px; line-height: 1.6; color: #334155;">
    Jika Anda yang melakukan perubahan ini, Anda dapat masuk kembali ke portal menggunakan kata sandi baru Anda:
</p>

<!-- CTA Button -->
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 16px 0; width: 100%;">
    <tr>
        <td align="center">
            <a href="{{ $loginUrl }}" class="btn-cta" style="display: inline-block; background-color: #2563eb; color: #ffffff !important; font-size: 14px; font-weight: 600; text-decoration: none; padding: 13px 28px; border-radius: 8px; box-shadow: 0 1px 2px rgba(37, 99, 235, 0.2);">
                Masuk ke Portal Layanan
            </a>
        </td>
    </tr>
</table>
@endsection