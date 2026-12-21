<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ForeignIdColumnDefinition;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_instance_roles', function (Blueprint $table) {
            $table->id();
            $table->string('instance_type', 50);
            $table->unsignedBigInteger('instance_id');
            $this->userReference($table, 'user_id')->constrained()->cascadeOnDelete();
            $table->string('role');
            $this->userReference($table, 'granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['instance_type', 'instance_id', 'user_id'], 'user_instance_roles_member_unique');
            // SQLite adds no index for a foreign key, MySQL does: declared to keep query plans the same
            $table->index('user_id');
        });

        Schema::create('user_instance_invitations', function (Blueprint $table) {
            $table->id();
            $table->string('instance_type', 50);
            $table->unsignedBigInteger('instance_id');
            $table->string('email');
            $table->string('role');
            // SHA-256 of the secret in the link; the secret itself is never stored
            $table->char('token_hash', 64)->unique();
            $this->userReference($table, 'invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $this->userReference($table, 'accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['instance_type', 'instance_id'], 'user_instance_invitations_instance_index');
        });

        Schema::create('user_instance_requests', function (Blueprint $table) {
            $table->id();
            $table->string('instance_type', 50);
            $table->unsignedBigInteger('instance_id');
            $this->userReference($table, 'user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('declined_at')->nullable();
            $this->userReference($table, 'decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['instance_type', 'instance_id', 'user_id'], 'user_instance_requests_member_unique');
            $table->index('user_id');
        });
    }

    // An installation that promoted its ULID to users.id before version 10 needs text columns to reference it
    private function userReference(Blueprint $table, string $column): ForeignIdColumnDefinition
    {
        return in_array(Schema::getColumnType('users', 'id'), ['char', 'varchar', 'string', 'text'], true)
            ? $table->foreignUuid32($column)
            : $table->foreignId($column);
    }

    public function down(): void
    {
        Schema::dropIfExists('user_instance_requests');
        Schema::dropIfExists('user_instance_invitations');
        Schema::dropIfExists('user_instance_roles');
    }
};
