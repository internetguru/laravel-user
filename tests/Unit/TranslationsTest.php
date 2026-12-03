<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class TranslationsTest extends TestCase
{
    public function test_every_locale_holds_the_same_keys()
    {
        $lang = __DIR__ . '/../../lang';

        foreach (glob("$lang/en/*.php") as $file) {
            $name = basename($file);
            $keys = array_keys(require $file);
            sort($keys);

            foreach (['cs', 'da'] as $locale) {
                $translated = array_keys(require "$lang/$locale/$name");
                sort($translated);

                $this->assertSame($keys, $translated, "lang/$locale/$name differs from lang/en/$name");
            }
        }
    }
}
