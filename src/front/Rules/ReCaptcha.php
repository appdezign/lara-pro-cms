<?php

namespace Lara\Front\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The reCAPTCHA v2 checkbox of a front form: Google confirms the token the
 * widget put in `g-recaptcha-response`. Used by FormController in production
 * when a site key is set. No token, an answer other than success, or no answer
 * at all fails the submission.
 */
class ReCaptcha implements ValidationRule
{
    private const VERIFY_URL = 'https://www.google.com/recaptcha/api/siteverify';

    /**
     * Also run when the field is missing: a form posted without the widget fails.
     */
    public bool $implicit = true;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '' || ! $this->verified($value)) {
            $fail(_q('lara-front::default.form.error_recaptcha_not_checked'));
        }
    }

    private function verified(string $token): bool
    {
        try {
            $response = Http::asForm()->timeout(10)->post(self::VERIFY_URL, [
                'secret' => config('lara.google_recaptcha_secret_key'),
                'response' => $token,
                'remoteip' => request()->ip(),
            ]);
        } catch (ConnectionException $e) {
            Log::warning('reCAPTCHA: Google could not be reached', ['message' => $e->getMessage()]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('reCAPTCHA: Google answered with an error', ['status' => $response->status()]);

            return false;
        }

        return $response->json('success') === true;
    }
}
