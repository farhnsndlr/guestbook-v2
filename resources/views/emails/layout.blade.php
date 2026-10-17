<!DOCTYPE html>
<html lang="id">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <title>@yield('title', 'Portal Layanan Ditdaya')</title>
        <style type="text/css">
            body, table, td, a { -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
            table, td { mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
            img { -ms-interpolation-mode: bicubic; border: 0; height: auto; line-height: 100%; outline: none; text-decoration: none; }
            table { border-collapse: collapse !important; }
            body { height: 100% !important; margin: 0 !important; padding: 0 !important; width: 100% !important; background-color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1e293b; }
            @media screen and (max-width: 600px) {
                .email-container { width: 100% !important; max-width: 100% !important; }
                .email-card { padding: 24px 18px !important; border-radius: 8px !important; }
                .btn-cta { display: block !important; width: 100% !important; box-sizing: border-box !important; text-align: center !important; }
            }
        </style>
    </head>
    <body style="margin: 0; padding: 0; background-color: #f8fafc; color: #1e293b; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; -webkit-font-smoothing: antialiased;">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color: #f8fafc; width: 100%;">
            <tr>
                <td align="center" style="padding: 32px 16px 40px 16px;">
                    <!-- Container Table -->
                    <table role="presentation" class="email-container" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width: 580px; width: 100%; margin: 0 auto;">
                        
                        <!-- Header Branding -->
                        <tr>
                            <td align="center" style="padding-bottom: 24px;">
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                    <tr>
                                        <td align="center">
                                            @php
                                                $configuredUrl = config('app.asset_url') ?: config('app.url');
                                                $isPublicHttps = is_string($configuredUrl)
                                                    && str_starts_with($configuredUrl, 'https://')
                                                    && ! str_contains($configuredUrl, 'localhost')
                                                    && ! str_contains($configuredUrl, '127.0.0.1');

                                                $logoBaseUrl = $isPublicHttps
                                                    ? rtrim($configuredUrl, '/')
                                                    : 'https://testgbook.duckdns.org';

                                                $logoUrl = $logoBaseUrl . '/logo-kemdiktisaintek.png';
                                            @endphp
                                            <img src="{{ $logoUrl }}" alt="Logo Tut Wuri Handayani" width="72" height="72" style="display: block; width: 72px; height: 72px; margin: 0 auto 16px auto;">
                                            <div style="font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b; margin-bottom: 4px;">
                                                Kementerian Pendidikan Tinggi, Sains, dan Teknologi
                                            </div>
                                            <div style="font-size: 18px; font-weight: 700; color: #0f172a; letter-spacing: -0.01em;">
                                                Portal Layanan Ditdaya
                                            </div>
                                            <div style="font-size: 12px; color: #0284c7; font-weight: 600; margin-top: 2px;">
                                                Direktorat Sumber Daya
                                            </div>
                                        </td>
                                    </tr>
                                </table>
                            </td>
                        </tr>

                        <!-- Main Content Card -->
                        <tr>
                            <td class="email-card" style="background-color: #ffffff; border-radius: 12px; border: 1px solid #e2e8f0; padding: 32px 28px; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);">
                                @yield('content')
                            </td>
                        </tr>

                        <!-- Footer -->
                        <tr>
                            <td align="center" style="padding-top: 28px; padding-bottom: 12px;">
                                <p style="margin: 0 0 6px 0; font-size: 12px; line-height: 1.5; color: #64748b;">
                                    Email ini dikirim secara otomatis oleh sistem <strong>Portal Layanan Ditdaya</strong>.<br>
                                    Mohon tidak membalas email ini secara langsung.
                                </p>
                                <p style="margin: 0 0 12px 0; font-size: 11px; line-height: 1.5; color: #94a3b8;">
                                    Direktorat Sumber Daya &middot; Ditjen Diktisaintek<br>
                                    Gedung D Kemdiktisaintek, Jl. Jenderal Sudirman, Senayan, Jakarta Pusat 10270
                                </p>
                                <p style="margin: 0; font-size: 11px; color: #cbd5e1;">
                                    &copy; {{ date('Y') }} Kementerian Pendidikan Tinggi, Sains, dan Teknologi. Hak cipta dilindungi.
                                </p>
                            </td>
                        </tr>

                    </table>
                </td>
            </tr>
        </table>
    </body>
</html>