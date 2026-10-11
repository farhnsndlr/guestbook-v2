<?php

namespace App\Services\GoogleCalendar;

use App\Enums\GoogleCalendarGatewayStatus;

class GoogleCalendarGatewayResult
{
    /**
     * @param  array<string, mixed>|null  $data
     */
    public function __construct(
        public GoogleCalendarGatewayStatus $status,
        public ?int $httpStatus = null,
        public ?string $errorCode = null,
        public ?string $message = null,
        public ?array $data = null,
    ) {}

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function success(?array $data = null, int $httpStatus = 200, ?string $message = null): self
    {
        return new self(
            status: GoogleCalendarGatewayStatus::Success,
            httpStatus: $httpStatus,
            errorCode: null,
            message: $message ?? 'Operasi Google Calendar berhasil.',
            data: $data,
        );
    }

    public static function notFound(?string $errorCode = 'event_not_found', ?string $message = null, int $httpStatus = 404): self
    {
        return new self(
            status: GoogleCalendarGatewayStatus::NotFound,
            httpStatus: $httpStatus,
            errorCode: $errorCode ?? 'event_not_found',
            message: $message ?? 'Event Google Calendar tidak ditemukan.',
            data: null,
        );
    }

    public static function conflict(?string $errorCode = 'event_conflict', ?string $message = null, int $httpStatus = 409): self
    {
        return new self(
            status: GoogleCalendarGatewayStatus::Conflict,
            httpStatus: $httpStatus,
            errorCode: $errorCode ?? 'event_conflict',
            message: $message ?? 'Konflik terjadi pada event Google Calendar.',
            data: null,
        );
    }

    public static function reconnectRequired(?string $errorCode = 'reconnect_required', ?string $message = null, ?int $httpStatus = null): self
    {
        return new self(
            status: GoogleCalendarGatewayStatus::ReconnectRequired,
            httpStatus: $httpStatus,
            errorCode: $errorCode ?? 'reconnect_required',
            message: $message ?? 'Koneksi Google Calendar perlu dihubungkan kembali.',
            data: null,
        );
    }

    public static function transientFailure(?string $errorCode = 'transient_failure', ?string $message = null, ?int $httpStatus = null): self
    {
        return new self(
            status: GoogleCalendarGatewayStatus::TransientFailure,
            httpStatus: $httpStatus,
            errorCode: $errorCode ?? 'transient_failure',
            message: $message ?? 'Terjadi kegagalan sementara saat menghubungi Google Calendar.',
            data: null,
        );
    }

    public static function permanentFailure(?string $errorCode = 'permanent_failure', ?string $message = null, ?int $httpStatus = null): self
    {
        return new self(
            status: GoogleCalendarGatewayStatus::PermanentFailure,
            httpStatus: $httpStatus,
            errorCode: $errorCode ?? 'permanent_failure',
            message: $message ?? 'Terjadi kegagalan permanen pada operasi Google Calendar.',
            data: null,
        );
    }

    public static function unknownMutation(?string $errorCode = 'mutation_timeout_unknown', ?string $message = null): self
    {
        return new self(
            status: GoogleCalendarGatewayStatus::UnknownMutation,
            httpStatus: null,
            errorCode: $errorCode ?? 'mutation_timeout_unknown',
            message: $message ?? 'Waktu habis saat mutasi Google Calendar; status event tidak diketahui.',
            data: null,
        );
    }

    public function isSuccess(): bool
    {
        return $this->status === GoogleCalendarGatewayStatus::Success;
    }

    public function isNotFound(): bool
    {
        return $this->status === GoogleCalendarGatewayStatus::NotFound;
    }

    public function isConflict(): bool
    {
        return $this->status === GoogleCalendarGatewayStatus::Conflict;
    }

    public function isReconnectRequired(): bool
    {
        return $this->status === GoogleCalendarGatewayStatus::ReconnectRequired;
    }

    public function isTransientFailure(): bool
    {
        return $this->status === GoogleCalendarGatewayStatus::TransientFailure;
    }

    public function isPermanentFailure(): bool
    {
        return $this->status === GoogleCalendarGatewayStatus::PermanentFailure;
    }

    public function isUnknownMutation(): bool
    {
        return $this->status === GoogleCalendarGatewayStatus::UnknownMutation;
    }
}
