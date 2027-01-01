<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            // NULL only for platform super admins.
            $table->foreignId('school_id')->nullable()->constrained()->restrictOnDelete();
            // FK to staff is added in the staff migration (table doesn't exist yet).
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->string('name', 100);
            // Clerks/teachers often have no email: they may log in with phone instead.
            $table->string('email')->nullable();
            $table->string('phone', 15)->nullable();
            $table->string('role', 20);                          // super_admin|owner|clerk|teacher
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->string('preferred_locale', 5)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();

            // Logins are unique per school (same person may work at two campuses).
            $table->unique(['school_id', 'email']);
            $table->unique(['school_id', 'phone']);
            $table->index(['school_id', 'role']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
