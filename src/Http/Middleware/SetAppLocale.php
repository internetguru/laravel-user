<?php

namespace InternetGuru\LaravelUser\Http\Middleware;

use InternetGuru\LaravelCommon\Http\Middleware\SetAppLocale as CommonSetAppLocale;
use InternetGuru\LaravelUser\Models\User;

// Adds the signed-in user's language to laravel-common's SetAppLocale
class SetAppLocale extends CommonSetAppLocale
{
    public function setLang(string $lang, bool $userSave = true): void
    {
        parent::setLang($lang, $userSave);
    }

    /**
     * @return array<string, string> language => domain
     */
    protected function langDomains(): array
    {
        return config('ig-user.lang_domains') ?? parent::langDomains();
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
