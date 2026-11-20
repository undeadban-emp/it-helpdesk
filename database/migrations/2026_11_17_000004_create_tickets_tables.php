<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Note: SQL Server rejects multiple cascade paths, so FKs to `users` use NO ACTION.
 * Only ticket -> child rows cascade.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->string('ticket_no', 20)->nullable()->unique();
            $table->foreignId('requester_id')->constrained('users');
            // DTRPayroll.dbo.Office.OfficeCode (no cross-database FK possible)
            $table->string('office_code', 5)->index();
            $table->foreignId('category_id')->constrained();
            $table->string('subject', 150);
            $table->text('description');
            $table->string('asset_tag', 50)->nullable();
            $table->string('contact_phone', 20)->nullable();
            $table->string('priority', 20)->default('normal');
            $table->string('status', 20)->default('submitted')->index();
            $table->foreignId('assigned_tech_id')->nullable()->constrained('users');
            $table->string('assignment_source', 20)->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'priority']);
        });

        // Timeline + audit log of everything that happens to a ticket.
        Schema::create('ticket_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('type', 20); // created | status | comment | assigned
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->text('body')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('ticket_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_attachments');
        Schema::dropIfExists('ticket_updates');
        Schema::dropIfExists('tickets');
    }
};
