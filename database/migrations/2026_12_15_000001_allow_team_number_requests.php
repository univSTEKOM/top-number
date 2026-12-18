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
        $this->setSqliteLogConstraint(false);

        try {
            // Retain the old recipient for history only. New requests target a team.
            ResumableChannelSchema::nullableForeign('number_requests', 'recipient_id', 'users');
            ResumableChannelSchema::columns('number_requests', ['responded_by_id' => fn (Blueprint $table) => $table->foreignId('responded_by_id')->nullable()]);
            ResumableChannelSchema::foreign('number_requests', 'responded_by_id', 'users', 'set null');
        } finally {
            $this->setSqliteLogConstraint(true);
        }
    }

    public function down(): void
    {
        if (DB::table('number_requests')->whereNull('recipient_id')->orWhereNotNull('responded_by_id')->exists()) {
            throw new RuntimeException('Cannot restore leader recipients while team requests exist.');
        }

        $this->setSqliteLogConstraint(false);

        Schema::table('number_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('responded_by_id');
            $table->dropForeign(['recipient_id']);
        });
        Schema::table('number_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('recipient_id')->nullable(false)->change();
            $table->foreign('recipient_id')->references('id')->on('users')->cascadeOnDelete();
        });

        $this->setSqliteLogConstraint(true);
    }

    private function setSqliteLogConstraint(bool $enabled): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        // SQLite rebuilds number_requests for column changes. Detach the child
        // constraint to prevent that rebuild from cascading into request logs.
        if ($enabled) {
            ResumableChannelSchema::foreign('number_request_logs', 'number_request_id', 'number_requests', 'cascade');
        } else {
            foreach (Schema::getForeignKeys('number_request_logs') as $key) {
                if ($key['columns'] === ['number_request_id']) {
                    Schema::table('number_request_logs', fn (Blueprint $table) => $table->dropForeign($key['name'] ?: ['number_request_id']));
                }
            }
        }
    }
};
