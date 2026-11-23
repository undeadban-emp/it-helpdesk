<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who changed what, when and from where. Append-only: rows are never updated or deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // null = system
            $table->string('action', 30); // created, updated, deleted, restored, login, logout, exported, viewed_sensitive
            $table->string('auditable_type', 150)->nullable();
            $table->string('auditable_id', 64)->nullable(); // string: records may live in other databases
            $table->string('label', 200)->nullable(); // readable name of the record at the time
            $table->text('old_values')->nullable(); // json
            $table->text('new_values')->nullable(); // json
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['auditable_type', 'auditable_id']);
            $table->index('action');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
