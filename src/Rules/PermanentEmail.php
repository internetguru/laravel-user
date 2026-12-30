<?php

namespace InternetGuru\LaravelUser\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

class PermanentEmail implements ValidationRule
{
    private const DOMAINS_FILE = __DIR__ . '/../../resources/temporary-email-domains.txt';

    /** Whether the domain of the email, or one above it, gives out temporary mailboxes. */
    public static function isTemporary(string $email): bool
    {
        $domain = rtrim(Str::lower(Str::afterLast($email, '@')), '.');
        $labels = explode('.', idn_to_ascii($domain) ?: $domain);
        $domains = "\n" . file_get_contents(self::DOMAINS_FILE);

        for (; count($labels) > 1; array_shift($labels)) {
            if (str_contains($domains, "\n" . implode('.', $labels) . "\n")) {
                return true;
            }
        }

        return false;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && self::isTemporary($value)) {
            $fail(__('ig-user::messages.register.temporary'));
        }
    }
}
