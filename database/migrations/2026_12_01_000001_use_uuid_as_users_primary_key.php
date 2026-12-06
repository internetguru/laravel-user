<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InternetGuru\LaravelUser\Models\User as BaseUser;
use InternetGuru\LaravelUser\Models\UserMerge;

/**
 * Key accounts by their uuid instead of a counter.
 *
 * `users.id` takes the 26-character value backfilled into `users.ulid`, which
 * is then dropped, and every column pointing at a user is repointed:
 *
 *  - columns with a foreign key constraint to `users.id`, found in the schema,
 *  - unconstrained integer columns named `user_id`, `*_user_id` or `*_by`,
 *    found in the schema, such as `users.created_by` and `sessions.user_id`,
 *  - polymorphic columns holding a user, found in the data, only on the rows
 *    addressing one, and laravel-common's `association_histories.associable`,
 *  - whatever else `ig-user.user_references` and `ig-user.user_morphs` list.
 *
 * Types change before values: a text key cannot be written into an integer
 * column. Once they have changed, both sides hold the old number as text, so
 * one UPDATE per column repoints it. A reference to an account that no longer
 * exists becomes NULL where the column allows it, stays in a polymorphic row,
 * and stops the migration before any change in a required column. Accounts
 * created without a ULID get one first. Pending queued jobs stop it, as they
 * name users by their old ids.
 *
 * `user_legacy_ids` keeps each old number, so sessions and remember-me cookies
 * naming one still sign in; LegacyUserId translates them on use.
 *
 * On SQLite the conversion runs in one transaction, so a failure changes nothing.
 *
 * An installation that already keys users by a string (it promoted the ULID on
 * its own) is left untouched.
 *
 * Irreversible. See down().
 */
return new class extends Migration
{
    // SQLite ignores its foreign key pragma inside a transaction, so rebuilding a referenced table would fail
    public $withinTransaction = false;

    private const KEY_LENGTH = 26;

    /** @var array<string, string> */
    private const MORPHS = [
        'association_histories' => 'associable',
    ];

    public function up(): void
    {
        if (! Schema::hasColumn('users', 'ulid')) {
            $this->guardAlreadyConverted();
            $this->createLegacyIds();

            return;
        }

        $this->guardPendingJobs();

        if (DB::getDriverName() !== 'sqlite') {
            $this->convert();

            return;
        }

        // With foreign keys off outside it, a transaction makes the whole conversion all or nothing
        $foreignKeys = DB::scalar('PRAGMA foreign_keys');
        DB::statement('PRAGMA foreign_keys = OFF');

        try {
            DB::transaction(function () {
                $this->convert();
                $this->assertNoForeignKeyViolations();
            });
        } finally {
            DB::statement('PRAGMA foreign_keys = ' . ($foreignKeys ? 'ON' : 'OFF'));
        }
    }

    public function down(): void
    {
        throw new RuntimeException(
            'Irreversible: the numeric user ids were overwritten; user_legacy_ids only maps them for signing in. '
            . 'Restore the database backup taken before this migration ran.'
        );
    }

    private function convert(): void
    {
        $this->backfillUlids();

        $constraints = $this->foreignKeysToUsers();
        $columns = $this->columnsToConvert($constraints);
        $this->guardRequiredReferences($columns);

        $views = $this->dropSqliteViews();
        // SQLite rebuilds a changed table with its constraints; elsewhere they block the type change
        $dropped = DB::getDriverName() === 'sqlite' ? [] : $constraints;

        $this->changeColumnTypes($columns, $dropped);

        Schema::withoutForeignKeyConstraints(function () use ($columns) {
            $counts = $this->repointColumns($columns);
            // Created only now, so its own foreign key is not among the columns to repoint
            $this->createLegacyIds();
            DB::table('user_legacy_ids')->insertUsing(['legacy_id', 'user_id'], DB::table('users')->select('id', 'ulid'));
            DB::table('users')->update(['id' => DB::raw($this->wrap('ulid'))]);
            $this->verify();
            $this->normalizeMerges();

            Log::info('Switched users to uuid keys', $counts);
        });

        $this->restoreForeignKeys($dropped);
        $this->dropUlidColumn();
        $this->restoreViews($views);
    }

    private function guardAlreadyConverted(): void
    {
        if (in_array(Schema::getColumnType('users', 'id'), ['char', 'varchar', 'string', 'text'], true)) {
            Log::info('Skipped switching users to uuid keys: users.id is already a string');

            return;
        }

        throw new RuntimeException('users.ulid is missing - run the migration that adds it first.');
    }

    /**
     * Accounts created after users.ulid was added never got one.
     */
    private function backfillUlids(): void
    {
        DB::table('users')
            ->where(fn (Builder $query) => $query->whereNull('ulid')->orWhere('ulid', ''))
            ->orderBy('id')
            ->get(['id', 'created_at'])
            ->each(fn (object $user) => DB::table('users')->where('id', $user->id)->update([
                'ulid' => strtolower((string) Str::ulid($user->created_at === null ? null : Carbon::parse($user->created_at))),
            ]));
    }

    /**
     * Fail before anything changes when a required column points at an account
     * that does not exist, since it cannot be repointed or cleared.
     *
     * @param  array<string, array<string, string|null>>  $columns
     */
    private function guardRequiredReferences(array $columns): void
    {
        foreach ($columns as $table => $tableColumns) {
            $nullable = array_column(Schema::getColumns($table), 'nullable', 'name');

            foreach ($tableColumns as $column => $morphType) {
                if ($nullable[$column] || $morphType !== null || ($table === 'users' && $column === 'id')) {
                    continue;
                }

                $missing = DB::table($table)
                    ->whereNotNull($column)
                    ->whereNotExists(fn (Builder $query) => $query->selectRaw('1')->from('users')
                        ->whereColumn('users.id', "{$table}.{$column}"))
                    ->count();

                if ($missing > 0) {
                    throw new RuntimeException("{$table}.{$column} points at {$missing} account(s) that do not exist.");
                }
            }
        }
    }

    /**
     * Rebuilding a table on SQLite re-parses every view, which fails while a view
     * selects from a table being rebuilt.
     *
     * @return list<array{name: string, definition: string}>
     */
    private function dropSqliteViews(): array
    {
        if (DB::getDriverName() !== 'sqlite') {
            return [];
        }

        $views = array_map(
            fn (array $view) => ['name' => $view['name'], 'definition' => $view['definition']],
            Schema::getViews()
        );

        foreach ($views as $view) {
            DB::statement('DROP VIEW ' . $this->wrap($view['name']));
        }

        return $views;
    }

    /**
     * @param  list<array{name: string, definition: string}>  $views
     */
    private function restoreViews(array $views): void
    {
        foreach ($views as $view) {
            DB::statement($view['definition']);
        }
    }

    /**
     * @return array<string, list<array{name: string|null, columns: list<string>, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}>>
     */
    private function foreignKeysToUsers(): array
    {
        $constraints = [];

        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $foreignKey) {
                if ($foreignKey['foreign_table'] === 'users' && $foreignKey['foreign_columns'] === ['id']) {
                    $constraints[$table['name']][] = $foreignKey;
                }
            }
        }

        return $constraints;
    }

    /**
     * Every column holding a user id, as table => column => morph type column or null.
     *
     * @param  array<string, list<array{columns: list<string>}>>  $constraints
     * @return array<string, array<string, string|null>>
     */
    private function columnsToConvert(array $constraints): array
    {
        $columns = ['users' => ['id' => null]];

        foreach ($constraints as $table => $foreignKeys) {
            foreach ($foreignKeys as $foreignKey) {
                $columns[$table][$foreignKey['columns'][0]] = null;
            }
        }

        $references = array_merge_recursive($this->namedReferences(), config('ig-user.user_references', []));

        foreach ($references as $table => $tableColumns) {
            foreach ($tableColumns as $column) {
                $columns[$table][$column] = null;
            }
        }

        $morphs = array_merge_recursive($this->morphsHoldingUsers(), self::MORPHS, config('ig-user.user_morphs', []));

        foreach ($morphs as $table => $tableMorphs) {
            foreach ((array) $tableMorphs as $morph) {
                $columns[$table]["{$morph}_id"] = "{$morph}_type";
            }
        }

        return $this->presentColumns($columns);
    }

    /**
     * Integer columns named like a reference to a user, unless a constraint points them elsewhere.
     *
     * @return array<string, list<string>>
     */
    private function namedReferences(): array
    {
        $references = [];

        foreach (Schema::getTables() as $table) {
            $constrained = array_merge([], ...array_column(Schema::getForeignKeys($table['name']), 'columns'));

            foreach (Schema::getColumns($table['name']) as $column) {
                if (preg_match('/^(user_id|.+_user_id|.+_by)$/', $column['name']) === 1
                    && preg_match('/int/i', $column['type_name']) === 1
                    && ! in_array($column['name'], $constrained, true)) {
                    $references[$table['name']][] = $column['name'];
                }
            }
        }

        return $references;
    }

    /**
     * Polymorphic relations, as table => morph names, with a row addressing a user.
     *
     * @return array<string, list<string>>
     */
    private function morphsHoldingUsers(): array
    {
        $morphs = [];

        foreach (Schema::getTables() as $table) {
            $names = array_column(Schema::getColumns($table['name']), 'name');

            foreach ($names as $name) {
                $morph = substr($name, 0, -5);

                if (str_ends_with($name, '_type') && in_array("{$morph}_id", $names, true)
                    && DB::table($table['name'])->whereIn($name, $this->userMorphTypes())->exists()) {
                    $morphs[$table['name']][] = $morph;
                }
            }
        }

        return $morphs;
    }

    /**
     * @param  array<string, array<string, string|null>>  $columns
     * @return array<string, array<string, string|null>>
     */
    private function presentColumns(array $columns): array
    {
        $present = [];

        foreach ($columns as $table => $tableColumns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($tableColumns as $column => $morphType) {
                if (Schema::hasColumn($table, $column)) {
                    $present[$table][$column] = $morphType;
                }
            }
        }

        return $present;
    }

    /**
     * One Schema::table() per table, so SQLite rebuilds each table once. The
     * referencing tables go first, `users.id` last. change() replaces the
     * definition, so nullability is restated from the current column.
     *
     * @param  array<string, array<string, string|null>>  $columns
     * @param  array<string, list<array{name: string|null, columns: list<string>}>>  $constraints
     */
    private function changeColumnTypes(array $columns, array $constraints): void
    {
        $users = ['users' => $columns['users']];
        unset($columns['users']);

        foreach ($columns + $users as $table => $tableColumns) {
            $nullable = array_column(Schema::getColumns($table), 'nullable', 'name');

            Schema::table($table, function (Blueprint $blueprint) use ($table, $tableColumns, $constraints, $nullable) {
                foreach ($constraints[$table] ?? [] as $foreignKey) {
                    $blueprint->dropForeign((string) $foreignKey['name']);
                }

                foreach (array_keys($tableColumns) as $column) {
                    $blueprint->char($column, self::KEY_LENGTH)->nullable($nullable[$column])->change();
                }
            });
        }
    }

    /**
     * @param  array<string, array<string, string|null>>  $columns
     * @return array<string, int>
     */
    private function repointColumns(array $columns): array
    {
        $counts = [];

        foreach ($columns as $table => $tableColumns) {
            foreach ($tableColumns as $column => $morphType) {
                if ($table === 'users' && $column === 'id') {
                    continue;
                }

                $counts["{$table}.{$column}"] = $this->repoint($table, $column, $morphType);
                $this->clearOrphans($table, $column, $morphType);
            }
        }

        return $counts;
    }

    /**
     * MySQL cannot update a table from a subquery on itself (users.created_by),
     * and SQLite cannot set a value from a joined table.
     */
    private function repoint(string $table, string $column, ?string $morphType): int
    {
        if (DB::getDriverName() !== 'sqlite') {
            return $this->rowsOf($table, $column, $morphType, 'c')
                ->join('users as p', 'p.id', '=', "c.{$column}")
                ->update(["c.{$column}" => DB::raw($this->wrap('p.ulid'))]);
        }

        $parent = 'SELECT p.' . $this->wrap('ulid') . ' FROM ' . $this->wrap('users') . ' p WHERE p.'
            . $this->wrap('id') . ' = ' . $this->wrap("{$table}.{$column}");

        return $this->rowsOf($table, $column, $morphType)
            ->whereRaw("EXISTS ({$parent})")
            ->update([$column => DB::raw("({$parent})")]);
    }

    /**
     * After repointing, a value of any other length addresses no account. A
     * polymorphic row keeps it, as it pointed at nothing before either.
     */
    private function clearOrphans(string $table, string $column, ?string $morphType): void
    {
        $orphans = $this->rowsOf($table, $column, $morphType)
            ->whereRaw('LENGTH(' . $this->wrap($column) . ') <> ' . self::KEY_LENGTH);

        $count = $orphans->count();

        if ($count === 0) {
            return;
        }

        $context = ['column' => "{$table}.{$column}", 'rows' => $count];

        if ($morphType !== null) {
            Log::warning('Left polymorphic references to accounts that do not exist', $context);

            return;
        }

        if (! array_column(Schema::getColumns($table), 'nullable', 'name')[$column]) {
            throw new RuntimeException("{$table}.{$column} points at {$count} account(s) that do not exist.");
        }

        $orphans->update([$column => null]);
        Log::warning('Cleared references to accounts that do not exist', $context);
    }

    /**
     * Pairs are stored in UserMerge::normalize() order, which the new keys may reverse.
     */
    private function normalizeMerges(): void
    {
        if (! Schema::hasTable('user_merges')) {
            return;
        }

        foreach (DB::table('user_merges')->get(['id', 'user_id', 'merged_user_id']) as $merge) {
            [$userId, $mergedUserId] = UserMerge::normalize($merge->user_id, $merge->merged_user_id);

            if ($userId === $merge->user_id) {
                continue;
            }

            $pair = ['user_id' => $userId, 'merged_user_id' => $mergedUserId];

            DB::table('user_merges')->where($pair)->exists()
                ? DB::table('user_merges')->where('id', $merge->id)->delete()
                : DB::table('user_merges')->where('id', $merge->id)->update($pair);
        }
    }

    /**
     * Sessions name accounts by their old number, which on MySQL would match a uuid starting with the same digits.
     */
    /**
     * Old numbers stay valid for signing in: sessions and remember-me cookies carry them for up to 400 days.
     */
    private function createLegacyIds(): void
    {
        if (Schema::hasTable('user_legacy_ids')) {
            return;
        }

        Schema::create('user_legacy_ids', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_id')->primary();
            $table->char('user_id', self::KEY_LENGTH)->index();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * A queued job or notification names its user by the old number.
     */
    private function guardPendingJobs(): void
    {
        if (Schema::hasTable('jobs') && DB::table('jobs')->exists()) {
            throw new RuntimeException('The queue holds pending jobs naming users by their old ids - let the queue finish first.');
        }
    }

    private function assertNoForeignKeyViolations(): void
    {
        $violations = DB::select('PRAGMA foreign_key_check');

        if ($violations !== []) {
            $tables = implode(', ', array_unique(array_map(fn (object $row) => $row->table, $violations)));

            throw new RuntimeException(count($violations) . " foreign key violation(s) after switching to uuid keys, in: {$tables}");
        }
    }

    private function verify(): void
    {
        $bad = DB::table('users')->whereRaw('LENGTH(' . $this->wrap('id') . ') <> ' . self::KEY_LENGTH)->count();

        if ($bad > 0) {
            throw new RuntimeException("users.id still holds {$bad} value(s) that are not a uuid.");
        }
    }

    private function rowsOf(string $table, string $column, ?string $morphType, ?string $alias = null): Builder
    {
        $prefix = $alias === null ? '' : "{$alias}.";
        $query = DB::table($alias === null ? $table : "{$table} as {$alias}")->whereNotNull("{$prefix}{$column}");

        return $morphType === null ? $query : $query->whereIn("{$prefix}{$morphType}", $this->userMorphTypes());
    }

    /**
     * @return list<string>
     */
    private function userMorphTypes(): array
    {
        $model = config('auth.providers.users.model', User::class);

        return array_values(array_unique([User::class, BaseUser::class, $model, (new $model)->getMorphClass()]));
    }

    /**
     * @param  array<string, list<array{name: string|null, columns: list<string>, foreign_columns: list<string>, on_update: string|null, on_delete: string|null}>>  $constraints
     */
    private function restoreForeignKeys(array $constraints): void
    {
        foreach ($constraints as $table => $foreignKeys) {
            Schema::table($table, function (Blueprint $blueprint) use ($foreignKeys) {
                foreach ($foreignKeys as $foreignKey) {
                    $definition = $blueprint->foreign($foreignKey['columns'], $foreignKey['name'])
                        ->references($foreignKey['foreign_columns'])
                        ->on('users');

                    if ($foreignKey['on_delete'] !== null) {
                        $definition->onDelete(strtolower($foreignKey['on_delete']));
                    }

                    if ($foreignKey['on_update'] !== null) {
                        $definition->onUpdate(strtolower($foreignKey['on_update']));
                    }
                }
            });
        }
    }

    /**
     * The index name is read rather than written, and SQLite refuses to drop a
     * column an index still covers.
     */
    private function dropUlidColumn(): void
    {
        foreach (Schema::getIndexes('users') as $index) {
            if ($index['columns'] === ['ulid']) {
                Schema::table('users', fn (Blueprint $blueprint) => $blueprint->dropIndex($index['name']));
            }
        }

        Schema::table('users', fn (Blueprint $blueprint) => $blueprint->dropColumn('ulid'));
    }

    private function wrap(string $value): string
    {
        return DB::getQueryGrammar()->wrap($value);
    }
};
