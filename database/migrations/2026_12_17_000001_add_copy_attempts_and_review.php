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
        ResumableChannelSchema::columns('contact_copy_batches', [
            'clipboard_uncertain' => fn (Blueprint $table) => $table->boolean('clipboard_uncertain')->default(false),
            'needs_review' => fn (Blueprint $table) => $table->boolean('needs_review')->default(false),
            'review_reason' => fn (Blueprint $table) => $table->text('review_reason')->nullable(),
            'last_attempt_at' => fn (Blueprint $table) => $table->timestamp('last_attempt_at')->nullable(),
            'last_retry_at' => fn (Blueprint $table) => $table->timestamp('last_retry_at')->nullable(),
            'attempt_count' => fn (Blueprint $table) => $table->unsignedInteger('attempt_count')->default(0),
            'completed_attempt_id' => fn (Blueprint $table) => $table->uuid('completed_attempt_id')->nullable(),
        ]);
        ResumableChannelSchema::index('contact_copy_batches', ['needs_review']);
        ResumableChannelSchema::create('contact_copy_attempts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('batch_id')->constrained('contact_copy_batches')->restrictOnDelete();
            $table->string('status', 16)->default('started');
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->text('failure_reason')->nullable();
            $table->timestamps();
        });
        ResumableChannelSchema::create('copy_batch_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('batch_id')->nullable()->constrained('contact_copy_batches')->restrictOnDelete();
            $table->uuid('attempt_id')->nullable()->index();
            // Snapshot IDs have no user/team foreign keys: audit survives deletion.
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_name')->nullable();
            $table->string('actor_role', 32)->nullable();
            $table->unsignedBigInteger('team_id')->nullable();
            $table->string('marketing_channel', 32)->nullable();
            $table->string('event', 48)->index();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16)->nullable();
            $table->text('reason')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->index(['actor_id', 'event', 'occurred_at'], 'copy_events_actor_event_date_index');
        });

        // Older prepared batches have no trustworthy attempt evidence. Hold them;
        // do not change their contacts, claims, actors, activity or target records.
        DB::transaction(function (): void {
            DB::table('contact_copy_batches')->where('status', 'prepared')
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('contact_copy_attempts')->whereColumn('batch_id', 'contact_copy_batches.id'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('copy_batch_events')->whereColumn('batch_id', 'contact_copy_batches.id'))
                ->orderBy('id')->chunkById(200, function ($batches): void {
                    foreach ($batches as $batch) {
                        DB::table('contact_copy_batches')->where('id', $batch->id)->update([
                            'clipboard_uncertain' => true, 'needs_review' => true,
                            'review_reason' => 'Batch versi lama: hasil clipboard belum dapat dibuktikan.',
                        ]);
                        DB::table('copy_batch_events')->insert([
                            'batch_id' => $batch->id, 'actor_id' => $batch->actor_id,
                            'actor_name' => $batch->actor_name, 'actor_role' => 'leader',
                            'team_id' => $batch->team_id, 'marketing_channel' => $batch->marketing_channel,
                            'event' => 'legacy_batch_held', 'from_status' => 'prepared', 'to_status' => 'prepared',
                            'reason' => 'Tidak ada bukti percobaan dari protokol sebelumnya.', 'occurred_at' => now(),
                        ]);
                    }
                });
        });
    }

    public function down(): void
    {
        if (DB::table('copy_batch_events')->exists() || DB::table('contact_copy_attempts')->exists()) {
            throw new RuntimeException('Attempt/audit evidence exists; rollback would erase it. Use a reviewed roll-forward.');
        }
        Schema::dropIfExists('copy_batch_events');
        Schema::dropIfExists('contact_copy_attempts');
        Schema::table('contact_copy_batches', function (Blueprint $table): void {
            $table->dropIndex(['needs_review']);
            $table->dropColumn(['clipboard_uncertain', 'needs_review', 'review_reason', 'last_attempt_at', 'last_retry_at', 'attempt_count', 'completed_attempt_id']);
        });
    }
};
