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
        $driver = DB::getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql', 'mariadb'], true)) {
            throw new RuntimeException('Rolling contact reservations require SQLite or MySQL/MariaDB.');
        }

        ResumableChannelSchema::create('contact_phone_reservations', function (Blueprint $table) {
            $table->string('normalized_phone')->primary();
            $table->dateTime('registered_at');
        });

        // Include archived registrations so deployment near month-end cannot reset the window.
        foreach (['contacts' => 'created_at', 'contact_histories' => 'original_created_at'] as $table => $timestamp) {
            DB::table($table)->whereNotNull('normalized_phone')->whereNotNull($timestamp)
                ->select('normalized_phone')->selectRaw("MAX($timestamp) AS registered_at")
                ->groupBy('normalized_phone')->orderBy('normalized_phone')->chunk(500, function ($rows): void {
                    foreach ($rows as $row) {
                        $existing = DB::table('contact_phone_reservations')->where('normalized_phone', $row->normalized_phone)->value('registered_at');
                        if ($existing === null || $existing < $row->registered_at) {
                            DB::table('contact_phone_reservations')->updateOrInsert(
                                ['normalized_phone' => $row->normalized_phone],
                                ['registered_at' => $row->registered_at]
                            );
                        }
                    }
                });
        }

        if ($driver === 'sqlite') {
            ResumableChannelSchema::trigger(<<<'SQL'
CREATE TRIGGER contacts_reserve_phone BEFORE INSERT ON contacts
BEGIN
    SELECT CASE WHEN NEW.normalized_phone IS NULL OR NEW.normalized_phone = '' OR NEW.created_at IS NULL
        THEN RAISE(ABORT, 'contact_phone_registration_required') END;
    INSERT INTO contact_phone_reservations (normalized_phone, registered_at)
        VALUES (NEW.normalized_phone, NEW.created_at)
        ON CONFLICT(normalized_phone) DO UPDATE SET registered_at = excluded.registered_at
        WHERE julianday(date(excluded.registered_at)) - julianday(date(contact_phone_reservations.registered_at)) >= 7;
    SELECT CASE WHEN changes() = 0 THEN RAISE(ABORT, 'contact_phone_rolling_duplicate') END;
END
SQL);
        } else {
            ResumableChannelSchema::trigger(<<<'SQL'
CREATE TRIGGER contacts_reserve_phone BEFORE INSERT ON contacts FOR EACH ROW
BEGIN
    DECLARE previous_registration DATETIME;
    IF NEW.normalized_phone IS NULL OR NEW.normalized_phone = '' OR NEW.created_at IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contact_phone_registration_required';
    END IF;
    INSERT INTO contact_phone_reservations (normalized_phone, registered_at)
        VALUES (NEW.normalized_phone, '1000-01-01 00:00:00')
        ON DUPLICATE KEY UPDATE normalized_phone = VALUES(normalized_phone);
    SELECT registered_at INTO previous_registration FROM contact_phone_reservations
        WHERE normalized_phone = NEW.normalized_phone FOR UPDATE;
    IF DATE(NEW.created_at) < DATE_ADD(DATE(previous_registration), INTERVAL 7 DAY) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'contact_phone_rolling_duplicate';
    END IF;
    UPDATE contact_phone_reservations SET registered_at = NEW.created_at WHERE normalized_phone = NEW.normalized_phone;
END
SQL);
        }
        // Keep registration protection installed throughout a resumed upgrade.
        foreach (Schema::getIndexes('contacts') as $index) {
            if ($index['unique'] && $index['columns'] === ['normalized_phone', 'dedup_week', 'marketing_channel']) {
                Schema::table('contacts', fn (Blueprint $table) => $table->dropUnique($index['name']));
            }
        }
    }

    public function down(): void
    {
        if (DB::table('contact_phone_reservations')->exists()) {
            throw new RuntimeException('Global registration evidence exists; rollback would erase duplicate protection. Use reviewed roll-forward.');
        }
        // Restore first: if valid rolling registrations conflict, rollback fails without losing protection.
        Schema::table('contacts', function (Blueprint $table) {
            $table->unique(['normalized_phone', 'dedup_week', 'marketing_channel']);
        });
        DB::unprepared('DROP TRIGGER IF EXISTS contacts_reserve_phone');
        Schema::dropIfExists('contact_phone_reservations');
    }
};
