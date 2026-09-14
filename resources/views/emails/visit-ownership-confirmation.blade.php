@extends('emails.layout')

@section('title', 'Konfirmasi akses riwayat kunjungan')

@section('content')
<h1 style="margin: 0 0 16px; font-size: 20px; font-weight: 700; color: #0f172a;">Konfirmasi akses riwayat kunjungan</h1>
<p style="font-size: 15px; line-height: 1.6; color: #334155;">Tautan ini hanya membuka halaman konfirmasi. Masuk dengan akun beralamat email sama, lalu tekan tombol konfirmasi untuk menambahkan kunjungan ke riwayat.</p>
<p style="margin-top: 24px;"><a href="{{ $confirmationUrl }}" style="display:inline-block;background:#2563eb;color:#fff;padding:12px 22px;border-radius:8px;text-decoration:none;font-weight:600;">Buka Konfirmasi</a></p>
<p style="font-size: 12px; color: #64748b; word-break: break-all;">{{ $confirmationUrl }}</p>
@endsection
