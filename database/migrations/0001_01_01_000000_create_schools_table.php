<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * schools = tenants. Money columns across the app are whole PKR stored as integers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 63)->unique();              // /s/{slug}/...
            $table->string('name', 150);
            $table->string('name_ur', 150)->nullable();
            $table->string('campus_name', 100)->nullable();     // "Johar Town Campus"
            $table->string('logo_path')->nullable();            // R2 object key
            $table->string('address')->nullable();
            $table->string('city', 60)->default('Lahore');
            $table->string('phone', 20)->nullable();
            $table->string('whatsapp_number', 15)->nullable();  // 923001234567
            $table->string('email')->nullable();
            $table->string('principal_name', 100)->nullable();

            // Locale & calendar
            $table->string('timezone', 40)->default('Asia/Karachi');
            $table->string('default_locale', 5)->default('en');                 // en | ur
            $table->unsignedTinyInteger('academic_year_start_month')->default(4); // April
            $table->unsignedTinyInteger('week_start_day')->default(1);           // Monday
            $table->json('working_days')->nullable();                            // [1..6] Mon-Sat

            // Fee policy defaults
            $table->unsignedTinyInteger('fee_due_day')->default(10);
            $table->unsignedInteger('late_fee_per_day')->default(0);
            $table->unsignedInteger('late_fee_fixed')->default(0);
            $table->unsignedInteger('late_fee_cap')->nullable();
            $table->string('challan_grouping', 10)->default('family');           // family | student

            // Bank details printed on the 3-copy challan
            $table->string('bank_name', 100)->nullable();
            $table->string('bank_branch', 100)->nullable();
            $table->string('bank_account_title', 150)->nullable();
            $table->string('bank_account_number', 40)->nullable();

            // Platform subscription
            $table->string('status', 20)->default('trial');                      // trial|active|suspended|archived
            $table->timestamp('trial_ends_at')->nullable();
            $table->unsignedSmallInteger('student_limit')->nullable();

            $table->json('settings')->nullable();                                // misc. feature toggles
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('schools');
    }
};
