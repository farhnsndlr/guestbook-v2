<?php

namespace App\Http\Requests\LeadershipCorrespondence;

use Illuminate\Foundation\Http\FormRequest;

class LeadershipCorrespondenceActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $correspondence = $this->route('leadershipCorrespondence');
        $visit = $this->route('visit');
        $appointment = $this->route('appointment');
        $subjectMatches = ($visit !== null && $correspondence?->visit_id === (is_string($visit) ? $visit : $visit->getKey()))
            || ($appointment !== null && $correspondence?->appointment_id === (is_string($appointment) ? $appointment : $appointment->getKey()));

        return $correspondence !== null
            && $subjectMatches
            && ($this->user()?->can($this->route()->getActionMethod(), $correspondence) ?? false);
    }

    public function rules(): array
    {
        return match ($this->route()->getActionMethod()) {
            'reject', 'requestRevision' => [
                'reason' => ['required', 'string', 'max:2000'],
                'public_notes' => ['nullable', 'string', 'max:5000'],
            ],
            'recordResponse' => [
                'public_response' => ['nullable', 'string', 'max:10000', 'required_without:internal_response'],
                'internal_response' => ['nullable', 'string', 'max:10000', 'required_without:public_response'],
            ],
            'verify', 'approve', 'forwardToLeadership', 'updateDirectorEmail' => [
                'director_email' => ['sometimes', 'nullable', 'string', 'email:rfc,filter', 'max:255'],
            ],
            default => [],
        };
    }
}
