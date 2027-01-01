<?php

namespace InternetGuru\LaravelUser\Support;

/** Names a browser and its system by the user agent, as well as one can: it is only what the browser claims. */
class Browser
{
    // In this order, as most browsers also claim to be Chrome or Safari
    private const BROWSERS = [
        'Edge' => '~\b(Edg|EdgA|EdgiOS)/~',
        'Opera' => '~\b(OPR|OPiOS|OPT)/~',
        'Samsung Internet' => '~\bSamsungBrowser/~',
        'Seznam' => '~\bSznProhlizec/~',
        'Vivaldi' => '~\bVivaldi/~',
        'Firefox' => '~\b(Firefox|FxiOS)/~',
        'Chrome' => '~\b(Chrome|CriOS)/~',
        'Safari' => '~\bSafari/~',
    ];

    // Android and iPhone first, as they also claim Linux and Mac OS X
    private const SYSTEMS = [
        'iPhone' => '~\biPhone\b~',
        'iPad' => '~\biPad\b~',
        'Android' => '~\bAndroid\b~',
        'Windows' => '~\bWindows\b~',
        'Mac' => '~\bMacintosh\b~',
        'ChromeOS' => '~\bCrOS\b~',
        'Linux' => '~\bLinux\b~',
    ];

    public function __construct(private string $userAgent) {}

    public function label(): string
    {
        $browser = $this->firstMatch(self::BROWSERS) ?? __('ig-user::user.devices.unknown');
        $system = $this->firstMatch(self::SYSTEMS);

        return $system === null ? $browser : __('ig-user::user.devices.name', ['browser' => $browser, 'system' => $system]);
    }

    public function icon(): string
    {
        return match ($this->firstMatch(self::SYSTEMS)) {
            'iPhone', 'Android' => 'fa-solid fa-fw fa-mobile-screen',
            'iPad' => 'fa-solid fa-fw fa-tablet-screen-button',
            default => 'fa-solid fa-fw fa-desktop',
        };
    }

    /** @param  array<string, string>  $patterns */
    private function firstMatch(array $patterns): ?string
    {
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $this->userAgent)) {
                return $name;
            }
        }

        return null;
    }
}
