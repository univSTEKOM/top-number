<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('number_requests', function (Blueprint $table) {
            // Leave historical requests unbound: their original teams cannot
            // be established safely from the leaders' current assignments.
            $table->foreignId('requester_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('recipient_team_id')->nullable()->constrained('teams')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('number_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requester_team_id');
            $table->dropConstrainedForeignId('recipient_team_id');
        });
    }
};
