<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 64)->unique();
            $table->string('scope', 24)->default('internal');
            $table->string('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->boolean('is_primary')->default(false);
            $table->primary(['user_id', 'role_id']);
        });

        Schema::create('menus', function (Blueprint $table) {
            $table->id();
            $table->string('module_key', 48)->default('template')->index();
            $table->string('label', 80);
            $table->string('menu_type', 20)->default('item'); // category | folder | item
            $table->string('subtitle', 120)->nullable();
            $table->string('icon', 48)->nullable();
            $table->string('tone', 24)->default('blue');
            $table->string('to', 120);
            $table->foreignId('parent_id')->nullable()->constrained('menus')->nullOnDelete();
            $table->integer('order_num')->default(0);
            $table->string('component_key', 80)->nullable();
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('menu_role', function (Blueprint $table) {
            $table->foreignId('menu_id')->constrained('menus')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['menu_id', 'role_id']);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('module_key', 48)->default('template')->index();
            $table->foreignId('menu_id')->nullable()->constrained('menus')->nullOnDelete();
            $table->string('name', 120);
            $table->string('slug', 80)->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 64)->nullable()->unique()->after('name');
            $table->string('role', 32)->default('user')->after('password')->index();
            $table->foreignId('active_role_id')->nullable()->after('role')->constrained('roles')->nullOnDelete();
            $table->boolean('is_active')->default(true)->after('active_role_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['active_role_id']);
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'role', 'active_role_id', 'is_active']);
        });

        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('menu_role');
        Schema::dropIfExists('menus');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('roles');
    }
};
