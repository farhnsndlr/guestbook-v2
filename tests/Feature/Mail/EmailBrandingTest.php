<?php

use App\Mail\LeadershipCorrespondenceStatusMail;
use App\Mail\NotificationMail;
use App\Mail\StaffVisitorMail;
use App\Mail\VisitOwnershipConfirmationMail;
use App\Models\User;
use App\Models\Visit;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

test('all notification email views render shared official branding with public https logo and preserve content', function (string $view, array $data, string $content) {
    Http::preventStrayRequests();
    $html = view('emails.'.$view, ['user' => new User(['name' => 'Pengguna Uji', 'email' => 'qa@example.test']), ...$data])->render();

    preg_match('/<img[^>]+alt="Logo Tut Wuri Handayani"[^>]*>/', $html, $logoMatches);
    expect($logoMatches)->toHaveCount(1);
    $logoTag = $logoMatches[0];

    expect($logoTag)->toContain('src="https://')
        ->toContain('/logo-kemdiktisaintek.png"')
        ->not->toContain('cid:')
        ->not->toContain('data:image/')
        ->not->toContain('127.0.0.1')
        ->not->toContain('localhost')
        ->not->toContain(public_path())
        ->toContain('width="72" height="72"');

    expect($html)->toContain('Portal Layanan Ditdaya')
        ->toContain('Direktorat Sumber Daya')
        ->toContain('Mohon tidak membalas email ini secara langsung.')
        ->toContain($content);

    expect(is_file(public_path('logo-kemdiktisaintek.png')))->toBeTrue();
})->with([
    ['notification', ['title' => 'Status Uji', 'body' => 'Pesan publik uji'], 'Pesan publik uji'],
    ['staff-visitor', ['mailSubject' => 'Pesan Uji', 'mailMessage' => 'Isi pesan uji'], 'Isi pesan uji'],
    ['visit-ownership-confirmation', ['confirmationUrl' => 'https://example.test/confirm'], 'https://example.test/confirm'],
    ['verify-email', ['url' => 'https://example.test/verify'], 'https://example.test/verify'],
    ['reset-password', ['url' => 'https://example.test/reset'], 'https://example.test/reset'],
    ['password-changed', ['changedAt' => '17 Oktober 2026', 'loginUrl' => 'https://example.test/login'], '17 Oktober 2026'],
]);

test('mailables and authentication mail notifications include public https logo without inline attachment overhead', function () {
    Http::preventStrayRequests();
    config(['mail.default' => 'array']);
    Mail::purge('array');

    $user = new User(['name' => 'Pengguna Uji', 'email' => 'qa@example.test']);
    $user->id = 123;
    $mails = [
        new NotificationMail('Status Uji', 'Pesan publik', 'https://example.test/detail'),
        new LeadershipCorrespondenceStatusMail('Status Uji', 'Pesan publik', 'https://example.test/history'),
        new StaffVisitorMail('Pesan Uji', 'Pesan publik'),
        new VisitOwnershipConfirmationMail(new Visit, 'https://example.test/confirm'),
        (new VerifyEmail)->toMail($user),
        (new ResetPassword('test-token'))->toMail($user),
        (new PasswordChangedNotification)->toMail($user),
    ];

    foreach ($mails as $mail) {
        $preview = (string) $mail->render();
        preg_match('/<img[^>]+alt="Logo Tut Wuri Handayani"[^>]*>/', $preview, $logoMatches);
        expect($logoMatches)->toHaveCount(1);
        $logoTag = $logoMatches[0];

        expect($logoTag)->toContain('src="https://')
            ->toContain('/logo-kemdiktisaintek.png"')
            ->not->toContain('cid:')
            ->not->toContain('data:image/')
            ->not->toContain('127.0.0.1')
            ->not->toContain('localhost')
            ->not->toContain(public_path())
            ->toContain('width="72" height="72"');

        if ($mail instanceof MailMessage) {
            app(MailChannel::class)->send($user, new class($mail) extends Notification
            {
                public function __construct(public MailMessage $mail) {}

                public function toMail(object $notifiable): MailMessage
                {
                    return $this->mail;
                }
            });
        } else {
            Mail::to('qa@example.test')->send($mail);
        }

        $email = Mail::getSymfonyTransport()->messages()->last()->getOriginalMessage();
        // Logo is served via public HTTPS URL; no heavy inline image attachment attached to email
        expect($email->getAttachments())->toHaveCount(0);

        preg_match('/<img[^>]+alt="Logo Tut Wuri Handayani"[^>]*>/', $email->getHtmlBody(), $emailMatches);
        expect($emailMatches)->toHaveCount(1);
        $sentLogoTag = $emailMatches[0];

        expect($sentLogoTag)->toContain('src="https://')
            ->toContain('/logo-kemdiktisaintek.png"')
            ->not->toContain('cid:')
            ->not->toContain('data:image/')
            ->not->toContain('127.0.0.1')
            ->not->toContain('localhost')
            ->not->toContain(public_path());
    }

    expect(Mail::getSymfonyTransport()->messages())->toHaveCount(7);
});

test('logo url dynamically adopts configured public https app url when available', function () {
    Http::preventStrayRequests();

    config(['app.url' => 'https://layanan.kemdiktisaintek.go.id']);
    $html = view('emails.notification', [
        'title' => 'Notifikasi Domain Kustom',
        'body' => 'Uji domain publik kustom',
        'url' => 'https://example.test/',
    ])->render();

    expect($html)->toContain('src="https://layanan.kemdiktisaintek.go.id/logo-kemdiktisaintek.png"');

    config(['app.asset_url' => 'https://cdn.kemdiktisaintek.go.id/assets']);
    $htmlCdn = view('emails.notification', [
        'title' => 'Notifikasi CDN Kustom',
        'body' => 'Uji CDN publik kustom',
        'url' => 'https://example.test/',
    ])->render();

    expect($htmlCdn)->toContain('src="https://cdn.kemdiktisaintek.go.id/assets/logo-kemdiktisaintek.png"');
});
