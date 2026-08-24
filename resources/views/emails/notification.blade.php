<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }}</title>
    </head>
    <body style="font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; color: #1f2933; background: #f4f5f6; margin: 0; padding: 0;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
            <tr>
                <td align="center" style="padding: 24px 12px;">
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 560px;">
                        <tr>
                            <td style="background: #ffffff; border-radius: 12px; padding: 28px 24px; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                                <h1 style="margin: 0 0 12px; font-size: 18px; color: #111827;">{{ $title }}</h1>
                                <p style="margin: 0 0 20px; font-size: 15px; line-height: 1.5; color: #4b5563;">{{ $body }}</p>
                                <p style="margin: 0 0 8px; font-size: 13px; color: #9ca3af;">
                                    {{ config('app.name') }} &middot; {{ now()->format('d M Y H:i') }} WITA
                                </p>
                                <p style="margin: 0;">
                                    <a href="{{ $url }}" style="display: inline-block; background: #2563eb; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 8px; font-size: 14px; font-weight: 600;">
                                        Buka di aplikasi
                                    </a>
                                </p>
                            </td>
                        </tr>
                    </table>
                </td>
            </tr>
        </table>
    </body>
</html>