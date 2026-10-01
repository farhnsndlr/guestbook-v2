<?php

namespace App\Rules;

use App\Services\ServiceBreakService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class NotDuringBreakTime implements ValidationRule
{
    public function __construct(
        protected ?ServiceBreakService $breakService = null
    ) {
        $this->breakService ??= app(ServiceBreakService::class);
    }

    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || empty($value)) {
            return;
        }

        try {
            $parsed = $this->breakService->parseDateTime($value);
        } catch (\Throwable) {
            return;
        }

        if ($this->breakService->isBreakTime($parsed)) {
            $fail($this->breakService->getBreakMessage());
        }
    }
}
