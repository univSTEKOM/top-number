<?php

use App\Support\ResumableChannelSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        ResumableChannelSchema::index('contacts', ['period_key', 'is_contacted'], 'contacts_period_status_index');
        ResumableChannelSchema::index('contacts', ['created_at'], 'contacts_created_at_index');
        ResumableChannelSchema::index('contact_histories', ['original_created_at'], 'contact_histories_original_created_at_index');
        ResumableChannelSchema::index('marketing_activities', ['occurred_at', 'id'], 'activities_occurred_id_index');
        ResumableChannelSchema::index('marketing_activities', ['source', 'is_contacted', 'occurred_at'], 'activities_source_status_date_index');
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropIndex('contacts_period_status_index');
            $table->dropIndex('contacts_created_at_index');
        });
        Schema::table('contact_histories', function (Blueprint $table): void {
            $table->dropIndex('contact_histories_original_created_at_index');
        });
        Schema::table('marketing_activities', function (Blueprint $table): void {
            $table->dropIndex('activities_occurred_id_index');
            $table->dropIndex('activities_source_status_date_index');
        });
    }
};
