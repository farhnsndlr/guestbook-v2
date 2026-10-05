<?php

namespace App\Http\Requests\LeadershipCorrespondence;

use App\Enums\LeadershipCorrespondenceStatus;
use App\Models\LeadershipCorrespondence;
use Illuminate\Foundation\Http\FormRequest;

class IndexLeadershipCorrespondenceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', LeadershipCorrespondence::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'status' => ['nullable', 'in:'.implode(',', array_column(LeadershipCorrespondenceStatus::cases(), 'value'))],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }
}
