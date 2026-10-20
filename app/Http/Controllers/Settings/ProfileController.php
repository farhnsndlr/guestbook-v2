<?php

namespace App\Http\Controllers\Settings;

use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Http\Requests\Settings\UpdateVisitorProfileRequest;
use App\Models\Visitor;
use App\Services\InstitutionService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();

        if ($user && $user->hasRole('Registered Visitor')) {
            return Inertia::render('settings/profile-visitor', [
                'mustVerifyEmail' => $user instanceof MustVerifyEmail,
                'status' => $request->session()->get('status'),
                'visitorProfile' => $user->visitor,
                'institutions' => app(InstitutionService::class)->search(null, 50)->map(fn ($i) => ['id' => $i->id, 'name' => $i->name])->values(),
            ]);
        }

        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'layout_variant' => $user->hasRole(RoleName::LEADERSHIP_SECRETARY->value) ? 'secretary' : ($user->hasRole(RoleName::STAFF->value) ? 'staff' : ($user->hasRole(RoleName::FRONT_OFFICE->value) ? 'front_office' : 'admin')),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->fill($request->validated());

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($user->staff) {
            $user->staff->update([
                'name' => $user->name,
                'email' => $user->email,
            ]);
        }

        if ($user->visitor) {
            $user->visitor->update([
                'name' => $user->name,
                'email' => $user->email,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Update the visitor's personal profile (single source of truth for
     * appointment prefill). Only Registered Visitors may update their own
     * Visitor record; the visitor is resolved from the authenticated user.
     */
    public function updateVisitorProfile(UpdateVisitorProfileRequest $request): RedirectResponse
    {
        /** @var Visitor $visitor */
        $visitor = $request->user()->visitor;
        $validated = $request->validated();

        $visitor->update($validated);

        if ($visitor->wasChanged('email')) {
            $request->user()->forceFill([
                'email' => $validated['email'],
                'email_verified_at' => null,
            ])->save();
        }

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
