<?php

namespace App\Enums;

use InternetGuru\LaravelCommon\Contracts\HasLabel;
use InternetGuru\LaravelCommon\Traits\RendersLabel;

/**
 * Fixture roles enum of an application: no instance names, and a case with a variant of its own.
 */
enum TeamRole: string implements HasLabel
{
    use RendersLabel;

    case HELPER = 'helper';
    case OWNER = 'owner';

    public function translation(): string
    {
        return ucfirst($this->value);
    }

    public function label(): string
    {
        return $this->translation();
    }

    public function variant(): ?string
    {
        return $this === self::OWNER ? 'warning' : null;
    }
}
