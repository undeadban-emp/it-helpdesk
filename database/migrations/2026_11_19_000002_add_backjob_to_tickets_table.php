<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A backjob is a new ticket filed because a repair failed again after the
     * original ticket was closed. It points back to the original ticket.
     */
    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            // No cascade: SQL Server rejects cascading self-references, and the history must stay.
            $table->foreignId('backjob_of_id')->nullable()->after('requester_id')->constrained('tickets');
        });
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('backjob_of_id');
        });
    }
};
