@extends('emails.layout')

@section('title', 'Verifikasi Alamat Email Anda — Portal Layanan Ditdaya')

@section('content')
<h1 style="margin: 0 0 16px 0; font-size: 20px; font-weight: 700; color: #0f172a; line-height: 1.3;">
    Verifikasi Alamat Email Anda
</h1>

<p style="margin: 0 0 16px 0; font-size: 15px; line-height: 1.6; color: #334155;">
    Halo <strong>{{ $user->name ?? 'Pengguna' }}</strong>,
</p>

<p style="margin: 0 0 16px 0; font-size: 15px; line-height: 1.6; color: #334155;">
    Anda menerima email ini karena baru saja mendaftar atau memperbarui alamat email pada <strong>Portal Layanan Ditdaya</strong>, Kementerian Pendidikan Tinggi, Sains, dan Teknologi.
</p>

<p style="margin: 0 0 24px 0; font-size: 15px; line-height: 1.6; color: #334155;">
    Untuk memastikan alamat email Anda benar dan dapat digunakan untuk menerima informasi layanan serta pemberitahuan resmi, silakan verifikasi alamat email Anda melalui tombol di bawah ini:
</p>

<!-- CTA Button -->
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 28px 0; width: 100%;">
    <tr>
        <td align="center">
            <a href="{{ $url }}" class="btn-cta" style="display: inline-block; background-color: #2563eb; color: #ffffff !important; font-size: 14px; font-weight: 600; text-decoration: none; padding: 13px 28px; border-radius: 8px; box-shadow: 0 1px 2px rgba(37, 99, 235, 0.2);">
                Verifikasi Email
            </a>
        </td>
    </tr>
</table>

<!-- Notice Box -->
<div style="background-color: #f8fafc; border-left: 3px solid #0284c7; padding: 12px 16px; border-radius: 4px; font-size: 13px; line-height: 1.5; color: #475569; margin-bottom: 20px;">
    <strong>Informasi Penting:</strong> Tautan verifikasi ini berlaku selama <strong>60 menit</strong> sejak email ini dikirimkan.
</div>

<p style="margin: 0 0 24px 0; font-size: 13px; line-height: 1.6; color: #64748b;">
    Jika Anda tidak merasa mendaftar atau membuat akun di Portal Layanan Ditdaya, Anda dapat mengabaikan email ini dengan aman.
</p>

<!-- Direct Link Fallback -->
<div style="border-top: 1px solid #f1f5f9; padding-top: 16px; margin-top: 16px;">
    <p style="margin: 0 0 6px 0; font-size: 12px; color: #94a3b8; line-height: 1.5;">
        Jika tombol di atas mengalami kendala, salin dan tempel tautan berikut pada peramban Anda:
    </p>
    <p style="margin: 0; font-size: 12px; line-height: 1.4; word-break: break-all;">
        <a href="{{ $url }}" style="color: #2563eb; text-decoration: underline;">{{ $url }}</a>
    </p>
</div>
@endsection