<?php

namespace InternetGuru\LaravelUser\Enums;

use InternetGuru\LaravelCommon\Contracts\HasLabel;
use InternetGuru\LaravelCommon\Traits\RendersLabel;

enum Role: string implements HasLabel
{
    use RendersLabel;

    case CUSTOMER = 'customer';
    case OPERATOR = 'operator';
    case SUPERVISOR = 'supervisor';
    case MANAGER = 'manager';
    case ADMIN = 'admin';

    public function level(): int
    {
        return match ($this) {
            self::CUSTOMER => 10,
            self::OPERATOR => 20,
            self::SUPERVISOR => 30,
            self::MANAGER => 40,
            self::ADMIN => 50,
        };
    }

    public function icon(): string
    {
        return match (true) {
            $this->level() >= 50 => 'fa-user-gear',
            $this->level() >= 40 => 'fa-user-tie',
            $this->level() >= 30 => 'fa-user-shield',
            $this->level() >= 20 => 'fa-user-nurse',
            default => 'fa-user',
        };
    }

    public function translation(): string
    {
        return match ($this) {
            self::CUSTOMER => __('ig-user::user.roles.customer'),
            self::OPERATOR => __('ig-user::user.roles.operator'),
            self::SUPERVISOR => __('ig-user::user.roles.supervisor'),
            self::MANAGER => __('ig-user::user.roles.manager'),
            self::ADMIN => __('ig-user::user.roles.admin'),
        };
    }

    /**
     * The name of the role held in one instance of the application, which an application words
     * for its domain without renaming the roles above.
     */
    public function instanceTranslation(): string
    {
        return match ($this) {
            self::CUSTOMER => __('ig-user::user.instance-roles.customer'),
            self::OPERATOR => __('ig-user::user.instance-roles.operator'),
            self::SUPERVISOR => __('ig-user::user.instance-roles.supervisor'),
            self::MANAGER => __('ig-user::user.instance-roles.manager'),
            self::ADMIN => __('ig-user::user.instance-roles.admin'),
        };
    }

    public function label(): string
    {
        return $this->translation();
    }

    /** None, so each role takes a color of its own from the palette the roles share. */
    public function variant(): ?string
    {
        return null;
    }

    /** A role is already recognized by its icon, which stands in for the dot. */
    protected function labelIcon(): string
    {
        return 'fa-solid fa-fw ' . $this->icon();
    }

    protected static function labelPaletteSeed(): int
    {
        return 20;
    }
}
