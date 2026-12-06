<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Builds the schema an installation had before users were keyed by a uuid.
 */
trait MigratesFromNumericUserIds
{
    private const UUID_MIGRATIONS = [
        '2026_12_01_000001_use_uuid_as_users_primary_key',
        '2026_12_02_000000_create_user_legacy_ids_table',
    ];

    protected function migrateToNumericUserIds(): void
    {
        // Run outside the test transaction, as a deployment does; SQLite ignores its foreign key pragma inside one
        DB::rollBack();
        Schema::withoutForeignKeyConstraints(function () {
            foreach (Schema::getTableListing(schemaQualified: false) as $table) {
                Schema::drop($table);
            }
        });
        $repository = $this->app['migrator']->getRepository();
        $repository->createRepository();
        foreach (self::UUID_MIGRATIONS as $migration) {
            $repository->log($migration, 1);
        }
        $this->artisan('migrate')->run();
        foreach (self::UUID_MIGRATIONS as $migration) {
            $repository->delete((object) ['migration' => $migration]);
        }
    }

    /**
     * @return array{id: int, ulid: string}
     */
    protected function insertNumericUser(string $email, ?int $createdBy = null, ?string $ulid = null): array
    {
        $ulid ??= strtolower((string) str()->ulid());
        $id = DB::table('users')->insertGetId([
            'name' => $email,
            'email' => $email,
            'role' => 'customer',
            'ulid' => $ulid,
            'created_by' => $createdBy,
        ]);

        return ['id' => $id, 'ulid' => $ulid];
    }

    protected function uuidMigration(): object
    {
        return require __DIR__ . '/../../database/migrations/' . self::UUID_MIGRATIONS[0] . '.php';
    }
}
