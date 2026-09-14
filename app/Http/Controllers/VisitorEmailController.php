<?php

namespace App\Http\Controllers;

use App\Http\Requests\SendVisitorEmailRequest;
use App\Mail\StaffVisitorMail;
use App\Models\Appointment;
use App\Models\Visit;
use App\Models\Visitor;
use App\Models\VisitorEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class VisitorEmailController extends Controller
{
    public function store(SendVisitorEmailRequest $request, Visitor $visitor): RedirectResponse
    {
        $this->authorize('create', [VisitorEmail::class, $visitor]);
        $data = $request->validated();
        $staffId = $request->user()->staff?->id;
        $visit = null;
        $appointment = null;

        if (($data['context_type'] ?? null) === 'visit') {
            $visit = Visit::query()->whereKey($data['context_id'])->where('visitor_id', $visitor->id)->where('staff_id', $staffId)->firstOrFail();
        } elseif (($data['context_type'] ?? null) === 'appointment') {
            $appointment = Appointment::query()->whereKey($data['context_id'])->where('visitor_id', $visitor->id)->where('staff_id', $staffId)->firstOrFail();
        }

        $visitor->loadMissing('user:id,email');
        $recipient = $visitor->contact_email;
        abort_unless($recipient !== null && filter_var($recipient, FILTER_VALIDATE_EMAIL), 422, 'Email pengunjung belum tersedia atau tidak valid.');

        $log = VisitorEmail::create([
            'user_id' => $request->user()->id,
            'visitor_id' => $visitor->id,
            'visit_id' => $visit?->id,
            'appointment_id' => $appointment?->id,
            'subject' => $data['subject'],
            'recipient' => $recipient,
            'status' => 'Sending',
        ]);

        try {
            Mail::to($recipient)->send(new StaffVisitorMail($data['subject'], $data['message']));
            $log->update(['status' => 'Sent', 'sent_at' => now()]);
        } catch (Throwable $exception) {
            DB::table('visitor_emails')->where('id', $log->id)->update(['status' => 'Failed', 'updated_at' => now()]);
            report($exception);

            return back()->withErrors(['email' => 'Email gagal dikirim. Periksa konfigurasi mailer lalu coba kembali.']);
        }

        $mailer = config('mail.default');
        $message = in_array($mailer, ['log', 'array'], true)
            ? 'Email diproses oleh mailer pengembangan; belum dikirim ke penyedia email.'
            : 'Email diterima oleh mailer untuk dikirim.';

        return back()->with('success', $message);
    }
}
