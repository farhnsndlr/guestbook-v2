<?php

namespace App\Http\Controllers;

use App\Models\Visit;
use App\Models\Visitor;
use App\Models\VisitOwnershipConfirmation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class VisitOwnershipConfirmationController extends Controller
{
    public function show(string $token): Response
    {
        $confirmation = $this->find($token);

        return Inertia::render('public/confirm-visit-ownership', [
            'token' => $token,
            'expired' => $confirmation->expires_at->isPast(),
            'used' => $confirmation->confirmed_at !== null,
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->hasVerifiedEmail(), 403);

        DB::transaction(function () use ($token, $user): void {
            $confirmation = VisitOwnershipConfirmation::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->firstOrFail();
            abort_if($confirmation->expires_at->isPast(), 410, 'Tautan konfirmasi telah kedaluwarsa.');

            if ($confirmation->confirmed_at !== null) {
                abort_unless($confirmation->confirmed_by === $user->id, 403);

                return;
            }

            abort_unless(hash_equals(strtolower($confirmation->email), strtolower($user->email)), 403);
            $profile = Visitor::query()->where('user_id', $user->id)->lockForUpdate()->firstOrFail();
            $visit = Visit::query()->lockForUpdate()->findOrFail($confirmation->visit_id);
            $sourceVisitor = Visitor::query()->lockForUpdate()->findOrFail($visit->visitor_id);
            abort_if($sourceVisitor->user_id !== null && $sourceVisitor->user_id !== $user->id, 409, 'Kunjungan telah dimiliki akun lain.');

            $visit->update(['visitor_id' => $profile->id]);
            $confirmation->update(['confirmed_at' => now(), 'confirmed_by' => $user->id]);
        });

        return redirect()->route('history.index')->with('success', 'Kunjungan berhasil ditambahkan ke riwayat pertemuan.');
    }

    private function find(string $token): VisitOwnershipConfirmation
    {
        abort_unless(strlen($token) === 64, 404);

        return VisitOwnershipConfirmation::query()->where('token_hash', hash('sha256', $token))->firstOrFail();
    }
}
