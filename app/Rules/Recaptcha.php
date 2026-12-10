<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Http;
use Throwable;

class Recaptcha implements ValidationRule
{
    public static function enabled(): bool
    {
        return config('services.recaptcha.enabled') === '1'
            && filled(config('services.recaptcha.site_key'))
            && filled(config('services.recaptcha.secret_key'));
    }

    /** @return array<int, mixed> */
    public static function rules(): array
    {
        return self::enabled() ? ['required', new self] : ['nullable'];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            $passed = Http::asForm()->timeout(10)->post('https://www.google.com/recaptcha/api/siteverify', [
                'secret' => config('services.recaptcha.secret_key'),
                'response' => $value,
                'remoteip' => request()->ip(),
            ])->json('success') === true;
        } catch (Throwable $exception) {
            report($exception);
            $passed = false;
        }

        if (! $passed) {
            $fail('Please complete the reCAPTCHA check again.');
        }
    }
}
