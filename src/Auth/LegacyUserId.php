<?php

namespace InternetGuru\LaravelUser\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InternetGuru\LaravelCommon\Support\Uuid32;

/**
 * Translates the numeric user ids sessions, remember-me cookies and queued jobs carried before
 * users were keyed by a uuid. Nothing else ever reaches a query on users.id: on MySQL a number
 * would match a uuid that starts with the same digits.
 */
final class LegacyUserId
{
    // Only a positive answer is kept, so a worker started before migrating still notices the table
    private static bool $mapExists = false;

    public static function resolve(mixed $id): ?string
    {
        if (Uuid32::isValid($id)) {
            return $id;
        }

        if (! self::isLegacy($id)) {
            return null;
        }

        if (! self::mapExists()) {
            return (string) $id;
        }

        return DB::table('user_legacy_ids')->where('legacy_id', $id)->value('user_id');
    }

    public static function isLegacy(mixed $id): bool
    {
        return is_int($id) || (is_string($id) && ctype_digit($id));
    }

    private static function mapExists(): bool
    {
        return self::$mapExists = self::$mapExists || Schema::hasTable('user_legacy_ids');
    }
}
