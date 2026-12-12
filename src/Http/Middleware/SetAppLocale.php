<?php

namespace InternetGuru\LaravelUser\Http\Middleware;

use InternetGuru\LaravelCommon\Http\Middleware\SetAppLocale as CommonSetAppLocale;
use InternetGuru\LaravelUser\Models\User;

/**
 * laravel-common's SetAppLocale with the signed-in user's language put ahead of the session
 * and saved whenever the user chooses one.
 */
class SetAppLocale extends CommonSetAppLocale
{
    /**
     * @return array<string, string> language => domain
     */
    protected function langDomains(): array
    {
        return config('ig-user.lang_domains') ?: parent::langDomains();
    }

    protected function preferredLocale(): ?string
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->lang;
    }

    protected function rememberLocale(string $lang): void
    {
        /** @var User|null $user */
        $user = auth()->user();
        if ($user) {
            $user->lang = $lang;
            $user->save();
        }
    }
}
