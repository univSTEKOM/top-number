<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->setSqliteLogConstraint(false);

        Schema::table('number_requests', function (Blueprint $table) {
            $table->dropForeign(['recipient_id']);
        });
        Schema::table('number_requests', function (Blueprint $table) {
            // Retain the old recipient for history only. New requests target a team.
            $table->unsignedBigInteger('recipient_id')->nullable()->change();
            $table->foreign('recipient_id')->references('id')->on('users')->nullOnDelete();
            $table->foreignId('responded_by_id')->nullable()->constrained('users')->nullOnDelete();
        });

        $this->setSqliteLogConstraint(true);
    }

    public function down(): void
    {
        if (DB::table('number_requests')->whereNull('recipient_id')->exists()) {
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
        Schema::table('number_request_logs', function (Blueprint $table) use ($enabled) {
            if ($enabled) {
                $table->foreign('number_request_id')->references('id')->on('number_requests')->cascadeOnDelete();
            } else {
                $table->dropForeign(['number_request_id']);
            }
        });
    }
};
