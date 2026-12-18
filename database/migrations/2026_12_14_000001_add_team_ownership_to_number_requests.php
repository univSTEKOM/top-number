<?php

use App\Support\ResumableChannelSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        ResumableChannelSchema::columns('number_requests', [
            // Leave historical requests unbound: their original teams cannot
            // be established safely from the leaders' current assignments.
            'requester_team_id' => fn (Blueprint $table) => $table->foreignId('requester_team_id')->nullable(),
            'recipient_team_id' => fn (Blueprint $table) => $table->foreignId('recipient_team_id')->nullable(),
        ]);
        ResumableChannelSchema::foreign('number_requests', 'requester_team_id', 'teams', 'set null');
        ResumableChannelSchema::foreign('number_requests', 'recipient_team_id', 'teams', 'set null');
    }

    public function down(): void
    {
        if (DB::table('number_requests')->whereNotNull('requester_team_id')->orWhereNotNull('recipient_team_id')->exists()) {
            throw new RuntimeException('Request team snapshots exist; use reviewed roll-forward.');
        }
        Schema::table('number_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requester_team_id');
            $table->dropConstrainedForeignId('recipient_team_id');
        });
    }
};
