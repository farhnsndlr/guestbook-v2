@extends('emails.layout')

@section('title', $title)

@section('content')
<h1 style="margin: 0 0 16px 0; font-size: 20px; font-weight: 700; color: #0f172a; line-height: 1.3;">
    {{ $title }}
</h1>

<div style="font-size: 15px; line-height: 1.6; color: #334155; margin-bottom: 20px;">
    {!! nl2br(e($body)) !!}
</div>

@if (!empty($details) && is_array($details))
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; margin-bottom: 24px;">
    <tr>
        <td style="padding: 16px;">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                @foreach ($details as $label => $val)
                <tr>
                    <td style="padding: 4px 0; font-size: 13px; color: #64748b; width: 140px; vertical-align: top;">
                        {{ $label }}
                    </td>
                    <td style="padding: 4px 0; font-size: 13px; font-weight: 600; color: #0f172a; vertical-align: top;">
                        {{ $val }}
                    </td>
                </tr>
                @endforeach
            </table>
        </td>
    </tr>
</table>
@endif

@if (!empty($notice))
<div style="background-color: #f8fafc; border-left: 3px solid #0284c7; padding: 12px 16px; border-radius: 4px; font-size: 13px; line-height: 1.5; color: #475569; margin-bottom: 24px;">
    {{ $notice }}
</div>
@endif

@if (!empty($url))
<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin: 0 0 20px 0; width: 100%;">
    <tr>
        <td align="center">
            <a href="{{ $url }}" class="btn-cta" style="display: inline-block; background-color: #2563eb; color: #ffffff !important; font-size: 14px; font-weight: 600; text-decoration: none; padding: 13px 28px; border-radius: 8px; box-shadow: 0 1px 2px rgba(37, 99, 235, 0.2);">
                {{ $buttonText ?? 'Buka di Aplikasi' }}
            </a>
        </td>
    </tr>
</table>

<!-- Direct Link Fallback -->
<div style="border-top: 1px solid #f1f5f9; padding-top: 16px; margin-top: 16px;">
    <p style="margin: 0 0 6px 0; font-size: 12px; color: #94a3b8; line-height: 1.5;">
        Jika tombol di atas mengalami kendala, salin dan tempel tautan berikut pada peramban Anda:
    </p>
    <p style="margin: 0; font-size: 12px; line-height: 1.4; word-break: break-all;">
        <a href="{{ $url }}" style="color: #2563eb; text-decoration: underline;">{{ $url }}</a>
    </p>
</div>
@endif
@endsection