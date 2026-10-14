<?php

namespace App\Providers;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Appointment;
use App\Models\Feedback;
use App\Models\HistoryClaim;
use App\Models\LeadershipCorrespondence;
use App\Models\Position;
use App\Models\Service;
use App\Models\ServiceHour;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\Team;
use App\Models\TeamAttendance;
use App\Models\User;
use App\Models\Visit;
use App\Models\Visitor;
use App\Policies\AppointmentPolicy;
use App\Policies\FeedbackPolicy;
use App\Policies\HistoryClaimPolicy;
use App\Policies\LeadershipCorrespondencePolicy;
use App\Policies\PositionPolicy;
use App\Policies\ServiceHourPolicy;
use App\Policies\ServicePolicy;
use App\Policies\StaffAttendancePolicy;
use App\Policies\StaffPolicy;
use App\Policies\TeamAttendancePolicy;
use App\Policies\TeamPolicy;
use App\Policies\UserPolicy;
use App\Policies\VisitorPolicy;
use App\Policies\VisitPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureAuthorization();
        $this->configureAuthEmails();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Model::shouldBeStrict(! app()->isProduction());
        Password::defaults(fn (): Password => Password::min(8));
    }

    /**
     * Configure the rate limiters for the application.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('global', function (Request $request) {
            return Limit::perMinute(1000)->by($request->ip());
        });
    }

    /**
     * Configure application authorization policies and gates.
     */
    protected function configureAuthorization(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Team::class, TeamPolicy::class);
        Gate::policy(Position::class, PositionPolicy::class);
        Gate::policy(Service::class, ServicePolicy::class);
        Gate::policy(Staff::class, StaffPolicy::class);
        Gate::policy(StaffAttendance::class, StaffAttendancePolicy::class);
        Gate::policy(TeamAttendance::class, TeamAttendancePolicy::class);
        Gate::policy(Visitor::class, VisitorPolicy::class);
        Gate::policy(HistoryClaim::class, HistoryClaimPolicy::class);
        Gate::policy(Appointment::class, AppointmentPolicy::class);
        Gate::policy(Visit::class, VisitPolicy::class);
        Gate::policy(Feedback::class, FeedbackPolicy::class);
        Gate::policy(ServiceHour::class, ServiceHourPolicy::class);
        Gate::policy(LeadershipCorrespondence::class, LeadershipCorrespondencePolicy::class);

        // Implicitly grant Administrator role all permissions
        Gate::before(function (User $user, string $ability, array $arguments): ?bool {
            $subject = $arguments[0] ?? null;
            if (
                str_starts_with($ability, 'leadership-correspondence.')
                || $ability === PermissionName::SERVICES_OWNERSHIP_OVERRIDE->value
                || $subject === LeadershipCorrespondence::class
                || $subject instanceof LeadershipCorrespondence
            ) {
                return null;
            }

            return $user->hasRole(RoleName::ADMINISTRATOR->value) ? true : null;
        });
    }

    /**
     * Configure customized transactional authentication emails.
     */
    protected function configureAuthEmails(): void
    {
        VerifyEmail::toMailUsing(function (User $notifiable, string $url): MailMessage {
            return (new MailMessage)
                ->subject('Verifikasi Alamat Email Anda — Portal Layanan Ditdaya')
                ->view('emails.verify-email', [
                    'user' => $notifiable,
                    'url' => $url,
                ]);
        });

        ResetPassword::toMailUsing(function (User $notifiable, string $token): MailMessage {
            $url = route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);

            return (new MailMessage)
                ->subject('Permintaan Atur Ulang Password — Portal Layanan Ditdaya')
                ->view('emails.reset-password', [
                    'user' => $notifiable,
                    'url' => $url,
                ]);
        });
    }
}
