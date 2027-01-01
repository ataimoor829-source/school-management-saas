<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Gap-free per-school document numbers (challan no., receipt no., admission no.).
        // Incremented under SELECT ... FOR UPDATE by the NumberSequence service.
        Schema::create('school_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->string('key', 40);                       // challan:2026 | receipt:2026 | admission | family
            $table->string('prefix', 20)->nullable();
            $table->unsignedInteger('next_value')->default(1);
            $table->unsignedTinyInteger('pad_length')->default(5);
            $table->timestamps();

            $table->unique(['school_id', 'key']);
        });

        // Audit trail: discounts, voids, cancellations, deletions (fee-leakage control).
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 60);                     // payment.voided, challan.cancelled ...
            $table->nullableMorphs('subject');
            $table->json('properties')->nullable();           // before/after values
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['school_id', 'created_at']);
            $table->index(['school_id', 'event']);
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->string('name', 100);                     // Eid ul Fitr, Iqbal Day ...
            $table->timestamps();

            $table->unique(['school_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('school_sequences');
    }
};
