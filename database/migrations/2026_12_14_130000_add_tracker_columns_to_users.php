<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The users table in databases created before these columns existed
     * still has a required password and no Trello fields. Fresh installs
     * already have them from the original migration.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'username')) {
                $table->string('username')->nullable()->unique();
            }
            if (! Schema::hasColumn('users', 'avatar_path')) {
                $table->string('avatar_path')->nullable();
            }
            if (! Schema::hasColumn('users', 'trello_member_id')) {
                $table->string('trello_member_id')->nullable()->unique();
            }
            if (! Schema::hasColumn('users', 'trello_username')) {
                $table->string('trello_username')->nullable()->index();
            }
        });

        $password = collect(Schema::getColumns('users'))->firstWhere('name', 'password');
        if ($password && ! $password['nullable']) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('password')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'trello_username')) {
                $table->dropIndex(['trello_username']);
                $table->dropColumn('trello_username');
            }
            if (Schema::hasColumn('users', 'trello_member_id')) {
                $table->dropUnique(['trello_member_id']);
                $table->dropColumn('trello_member_id');
            }
            if (Schema::hasColumn('users', 'avatar_path')) {
                $table->dropColumn('avatar_path');
            }
            if (Schema::hasColumn('users', 'username')) {
                $table->dropUnique(['username']);
                $table->dropColumn('username');
            }
        });
    }
};
