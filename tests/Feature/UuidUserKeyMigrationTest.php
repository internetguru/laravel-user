<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InternetGuru\LaravelCommon\Support\Uuid32;
use RuntimeException;
use Tests\Concerns\MigratesFromNumericUserIds;
use Tests\TestCase;

class UuidUserKeyMigrationTest extends TestCase
{
    use MigratesFromNumericUserIds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateToNumericUserIds();
    }

    public function test_numeric_user_ids_are_replaced_by_the_uuid_everywhere()
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        });
        Schema::create('locations', function (Blueprint $table) {
            $table->id();
        });
        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by')->nullable()->index();
            $table->unsignedBigInteger('owner')->nullable();
            $table->foreignId('moved_by')->nullable()->constrained('locations');
        });
        Schema::create('tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
        });
        DB::statement('CREATE VIEW order_owners AS SELECT orders.id, users.email FROM orders JOIN users ON users.id = orders.user_id');
        config(['ig-user.user_references' => ['reservations' => ['owner']]]);

        $alice = $this->insertNumericUser('alice@example.com');
        $bob = $this->insertNumericUser('bob@example.com', createdBy: $alice['id']);
        $orphaned = $this->insertNumericUser('carol@example.com', createdBy: 999);
        DB::table('socialites')->insert(['user_id' => $alice['id'], 'provider' => 'google', 'provider_id' => '1', 'email' => 'alice@example.com', 'name' => 'Alice']);
        DB::table('user_merges')->insert(['user_id' => $alice['id'], 'merged_user_id' => $bob['id']]);
        DB::table('orders')->insert(['user_id' => $bob['id']]);
        DB::table('locations')->insert(['id' => $alice['id']]);
        DB::table('reservations')->insert([
            ['created_by' => $alice['id'], 'owner' => $bob['id'], 'moved_by' => $alice['id']],
            ['created_by' => 999, 'owner' => null, 'moved_by' => null],
        ]);
        DB::table('tokens')->insert([
            ['tokenable_type' => User::class, 'tokenable_id' => $bob['id']],
            ['tokenable_type' => 'App\Models\Location', 'tokenable_id' => $bob['id']],
        ]);
        DB::table('association_histories')->insert([
            ['associable_type' => User::class, 'associable_id' => $alice['id'], 'column_name' => 'name', 'author_id' => $bob['id']],
            ['associable_type' => 'App\Models\Location', 'associable_id' => $alice['id'], 'column_name' => 'name', 'author_id' => null],
        ]);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertFalse(Schema::hasColumn('users', 'ulid'));
        $this->assertSame([$alice['ulid'], $bob['ulid'], $orphaned['ulid']], DB::table('users')->orderBy('email')->pluck('id')->all());
        $this->assertSame($alice['ulid'], DB::table('users')->where('id', $bob['ulid'])->value('created_by'));
        $this->assertNull(DB::table('users')->where('id', $orphaned['ulid'])->value('created_by'));
        $this->assertSame($alice['ulid'], DB::table('socialites')->value('user_id'));
        $this->assertEquals((object) ['user_id' => $alice['ulid'], 'merged_user_id' => $bob['ulid']], DB::table('user_merges')->first(['user_id', 'merged_user_id']));
        $this->assertSame($bob['ulid'], DB::table('orders')->value('user_id'));
        $this->assertSame([$alice['ulid'], null], DB::table('reservations')->orderBy('id')->pluck('created_by')->all());
        $this->assertSame($bob['ulid'], DB::table('reservations')->orderBy('id')->value('owner'));
        $this->assertSame($alice['id'], DB::table('reservations')->orderBy('id')->value('moved_by'));
        $this->assertSame([$bob['ulid'], (string) $bob['id']], DB::table('tokens')->orderBy('id')->pluck('tokenable_id')->all());
        $this->assertSame([$alice['ulid'], (string) $alice['id']], DB::table('association_histories')->orderBy('id')->pluck('associable_id')->all());
        $this->assertSame($bob['ulid'], DB::table('association_histories')->orderBy('id')->value('author_id'));
        $this->assertSame('bob@example.com', DB::table('order_owners')->value('email'));
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

        DB::table('association_histories')->delete();
        User::find($bob['ulid'])->delete();
        $this->assertSame(0, DB::table('orders')->count());
    }

    public function test_new_accounts_get_a_base32_uuid()
    {
        $this->artisan('migrate')->assertSuccessful();

        $user = User::factory()->create();

        $this->assertTrue(Uuid32::isValid($user->id));
        $this->assertSame($user->id, $user->uuid32());
        $this->assertStringStartsWith(route('users.show', $user), $user->uuid32Url());
        $this->assertTrue(User::find($user->id)->is($user));
    }

    public function test_an_installation_already_keyed_by_a_string_is_left_alone()
    {
        $this->artisan('migrate')->assertSuccessful();
        $user = User::factory()->create();

        Schema::drop('user_legacy_ids');

        $this->uuidMigration()->up();

        $this->assertSame($user->id, DB::table('users')->value('id'));
        $this->assertSame(0, DB::table('user_legacy_ids')->count());
    }

    public function test_instance_tables_reference_users_by_text_once_users_are_keyed_by_a_string()
    {
        $this->artisan('migrate')->assertSuccessful();
        Schema::drop('user_instance_requests');
        Schema::drop('user_instance_invitations');
        Schema::drop('user_instance_roles');

        (require __DIR__ . '/../../database/migrations/2026_11_30_000000_create_user_instance_tables.php')->up();

        $user = User::factory()->create();
        DB::table('user_instance_roles')->insert(['instance_type' => 'shop', 'instance_id' => 1, 'user_id' => $user->id, 'granted_by' => $user->id, 'role' => 'customer']);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
        foreach (['user_instance_roles' => ['user_id', 'granted_by'], 'user_instance_invitations' => ['invited_by', 'accepted_by'], 'user_instance_requests' => ['user_id', 'decided_by']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertNotSame('integer', Schema::getColumnType($table, $column), "$table.$column");
            }
        }
    }

    public function test_a_missing_reference_in_a_required_column_stops_the_migration_before_any_change()
    {
        $user = $this->insertNumericUser('alice@example.com');
        DB::statement('CREATE VIEW emails AS SELECT email FROM users');
        DB::statement('PRAGMA foreign_keys = OFF');
        DB::table('socialites')->insert(['user_id' => $user['id'] + 1, 'provider' => 'google', 'provider_id' => '1', 'email' => 'x@example.com', 'name' => 'X']);
        DB::statement('PRAGMA foreign_keys = ON');

        try {
            $this->uuidMigration()->up();
            $this->fail('The migration did not stop.');
        } catch (RuntimeException $e) {
            $this->assertSame('socialites.user_id points at 1 account(s) that do not exist.', $e->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('users', 'ulid'));
        $this->assertSame($user['id'], DB::table('users')->value('id'));
        $this->assertSame('alice@example.com', DB::table('emails')->value('email'));
    }

    public function test_accounts_without_a_ulid_get_one()
    {
        $user = $this->insertNumericUser('alice@example.com');
        DB::table('users')->update(['ulid' => null]);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertTrue(Uuid32::isValid(DB::table('users')->value('id')));
        $this->assertNotSame((string) $user['id'], DB::table('users')->value('id'));
    }

    public function test_merged_pairs_stay_in_normalized_order_and_can_be_unmerged()
    {
        $first = $this->insertNumericUser('first@example.com', ulid: '01m8zzzzzzzzzzzzzzzzzzzzzz');
        $second = $this->insertNumericUser('second@example.com', ulid: '01m8000000000000000000000a');
        DB::table('user_merges')->insert(['user_id' => $first['id'], 'merged_user_id' => $second['id']]);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertEquals(
            (object) ['user_id' => $second['ulid'], 'merged_user_id' => $first['ulid']],
            DB::table('user_merges')->first(['user_id', 'merged_user_id'])
        );
        User::find($first['ulid'])->unmergeFrom(User::find($second['ulid']));
        $this->assertSame(0, DB::table('user_merges')->count());
    }

    public function test_sessions_and_histories_of_deleted_accounts_are_kept_and_old_ids_are_mapped()
    {
        $alice = $this->insertNumericUser('alice@example.com');
        $bob = $this->insertNumericUser('bob@example.com');
        DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $alice['id'], 'payload' => '', 'last_activity' => 0]);
        DB::table('association_histories')->insert(['associable_type' => User::class, 'associable_id' => 999, 'column_name' => 'name']);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertSame($alice['ulid'], DB::table('sessions')->value('user_id'));
        $this->assertSame('999', DB::table('association_histories')->value('associable_id'));
        $this->assertEquals(
            [$alice['id'] => $alice['ulid'], $bob['id'] => $bob['ulid']],
            DB::table('user_legacy_ids')->orderBy('legacy_id')->pluck('user_id', 'legacy_id')->all()
        );
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

        User::find($bob['ulid'])->delete();
        $this->assertSame(1, DB::table('user_legacy_ids')->count());
    }

    public function test_pending_jobs_stop_the_migration()
    {
        $this->insertNumericUser('alice@example.com');
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => 0, 'created_at' => 0]);

        $this->expectExceptionMessage('The queue holds pending jobs');

        $this->uuidMigration()->up();
    }
}
