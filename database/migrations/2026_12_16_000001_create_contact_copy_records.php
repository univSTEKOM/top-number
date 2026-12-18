<?php

use App\Services\LegacyActivityPreserver;
use App\Support\ResumableChannelSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        ResumableChannelSchema::create('contact_copy_batches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->unsignedBigInteger('team_id')->index();
            $table->string('actor_name');
            $table->string('marketing_channel', 32);
            $table->string('status', 16)->default('prepared');
            $table->timestamp('copied_at')->nullable();
            $table->timestamps();
        });

        ResumableChannelSchema::create('contact_copy_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('batch_id')->constrained('contact_copy_batches')->restrictOnDelete();
            // Snapshots deliberately survive contact archival and user/team deletion.
            $table->unsignedBigInteger('original_contact_id')->index();
            $table->string('contact_name')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('phone');
            $table->string('normalized_phone', 20)->nullable();
            $table->unique(['batch_id', 'original_contact_id']);
        });

        ResumableChannelSchema::create('marketing_activities', function (Blueprint $table): void {
            $table->id();
            $table->string('activity_key')->unique();
            $table->string('source', 32); // clipboard_copy or legacy_status
            $table->unsignedBigInteger('original_contact_id')->nullable()->index();
            $table->unsignedBigInteger('team_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_name')->nullable();
            $table->string('marketing_channel');
            $table->foreignUuid('batch_id')->nullable()->constrained('contact_copy_batches')->restrictOnDelete();
            $table->string('contact_name')->nullable();
            $table->string('phone');
            $table->string('normalized_phone')->nullable();
            $table->json('legacy_evidence')->nullable();
            $table->boolean('is_contacted')->default(true);
            $table->boolean('review_required')->default(false);
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'marketing_channel', 'occurred_at'], 'activities_user_channel_date_index');
            $table->index(['team_id', 'occurred_at']);
            $table->index(['team_id', 'normalized_phone', 'is_contacted'], 'activities_team_phone_status_index');
        });

        ResumableChannelSchema::create('team_contact_claims', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('team_id');
            $table->string('normalized_phone', 20);
            $table->foreignUuid('batch_id')->constrained('contact_copy_batches')->restrictOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->unique(['team_id', 'normalized_phone']);
        });

        ResumableChannelSchema::columns('contacts', ['pending_copy_batch_id' => function (Blueprint $table): void {
            // Adding a foreign key rebuilds SQLite contacts and drops its existing
            // registration trigger. A nullable indexed pointer avoids that rebuild.
            $table->uuid('pending_copy_batch_id')->nullable();
        }]);
        ResumableChannelSchema::index('contacts', ['pending_copy_batch_id']);
        ResumableChannelSchema::index('contacts', ['team_id', 'period_key', 'is_contacted'], 'contacts_team_period_status_index');

        // Keep the original history rows as well as the immutable activity snapshots.
        // Alter the child table only, preserving the contacts registration trigger.
        ResumableChannelSchema::columns('contact_channel_histories', [
            'original_contact_id' => fn (Blueprint $table) => $table->unsignedBigInteger('original_contact_id')->nullable(),
            'original_marketing_user_id' => fn (Blueprint $table) => $table->unsignedBigInteger('original_marketing_user_id')->nullable(),
        ]);
        ResumableChannelSchema::index('contact_channel_histories', ['original_contact_id']);
        // Fill only absent snapshots before changing FK behavior. Never overwrite originals.
        DB::table('contact_channel_histories')->whereNull('original_contact_id')->whereNotNull('contact_id')->update(['original_contact_id' => DB::raw('contact_id')]);
        DB::table('contact_channel_histories')->whereNull('original_marketing_user_id')->whereNotNull('marketing_user_id')->update(['original_marketing_user_id' => DB::raw('marketing_user_id')]);
        ResumableChannelSchema::nullableHistoryForeign('contact_id', 'contacts');
        ResumableChannelSchema::nullableHistoryForeign('marketing_user_id', 'users');

        // Preserve all existing channel evidence before contacts may be archived.
        // No legacy status, team assignment, or account is reconciled automatically.
        DB::transaction(fn () => (new LegacyActivityPreserver)->preserve());
    }

    public function down(): void
    {
        // Rolling back must never discard a recorded copy or an unresolved reservation.
        if (DB::table('contact_copy_batches')->exists()
            || DB::table('marketing_activities')->exists()
            || DB::table('contact_channel_histories')->whereNull('contact_id')->exists()) {
            throw new RuntimeException('Copy/activity records exist. Preserve and reconcile them before rollback.');
        }

        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropIndex(['pending_copy_batch_id']);
            $table->dropColumn('pending_copy_batch_id');
            $table->dropIndex('contacts_team_period_status_index');
        });
        Schema::dropIfExists('marketing_activities');
        Schema::dropIfExists('team_contact_claims');
        Schema::dropIfExists('contact_copy_items');
        Schema::dropIfExists('contact_copy_batches');
        Schema::table('contact_channel_histories', function (Blueprint $table): void {
            $table->dropForeign(['contact_id']);
            $table->dropForeign(['marketing_user_id']);
        });
        Schema::table('contact_channel_histories', function (Blueprint $table): void {
            $table->unsignedBigInteger('contact_id')->nullable(false)->change();
            $table->unsignedBigInteger('marketing_user_id')->nullable(false)->change();
            $table->dropIndex(['original_contact_id']);
            $table->dropColumn(['original_contact_id', 'original_marketing_user_id']);
            $table->foreign('contact_id')->references('id')->on('contacts')->cascadeOnDelete();
            $table->foreign('marketing_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }
};
