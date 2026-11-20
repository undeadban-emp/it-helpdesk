<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // An office asks for IT personnel to assist at an event (seminar, meeting, training...).
        Schema::create('personnel_requests', function (Blueprint $table) {
            $table->id();
            $table->string('request_no', 20)->nullable()->unique(); // PR-2026-00001, set after insert
            $table->foreignId('requester_id')->constrained('users');
            $table->string('office_code', 20);
            $table->string('title', 150);
            $table->string('event_type', 20);
            $table->string('venue', 200);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedTinyInteger('personnel_count')->default(1);
            $table->json('roles_needed')->nullable();
            $table->json('equipment')->nullable();
            $table->string('equipment_other', 255)->nullable();
            $table->text('purpose')->nullable();
            $table->string('contact_name', 100)->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->string('memo_path')->nullable();
            $table->string('memo_original_name')->nullable();
            $table->string('status', 20)->default('pending');
            $table->text('decision_note')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });

        // IT staff assigned to a request.
        Schema::create('personnel_request_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('assigned_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->unique(['personnel_request_id', 'user_id']);
        });

        // Timeline + audit log, like ticket_updates.
        Schema::create('personnel_request_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('personnel_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('type', 20); // created | status | assigned | comment
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('body')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('personnel_request_updates');
        Schema::dropIfExists('personnel_request_assignments');
        Schema::dropIfExists('personnel_requests');
    }
};
