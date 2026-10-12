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
        $validStatuses = implode(',', array_column(LeadershipCorrespondenceStatus::cases(), 'value'));

        return [
            'status' => ['nullable', 'string', 'in:all,'.$validStatuses],
            'search' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
        ];
    }
}
