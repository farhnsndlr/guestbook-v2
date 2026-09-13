<?php

namespace App\Http\Requests\Visitor;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexStaffVisitorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && $user->hasRole(RoleName::STAFF->value)
            && $user->hasPermissionTo(PermissionName::VISITORS_VIEW->value);
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'sort_by' => ['nullable', Rule::in(['name', 'last_activity_at'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'return_to' => ['nullable', 'string', 'max:2048'],
            'staff_id' => ['prohibited'],
        ];
    }
}
