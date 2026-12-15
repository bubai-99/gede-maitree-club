<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meetings and minutes: a committee meeting or the AGM is scheduled with a title, time, place
 * and agenda; afterwards the secretary writes the minutes and decisions, records who came, and
 * publishes them. Published minutes are locked until reopened (logged).
 *
 * attendees (already there) holds the user ids of committee members who were present.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->string('title', 150)->default('')->after('kind');
            $table->string('title_bn', 150)->nullable()->after('title');
            $table->timestamp('starts_at')->nullable()->after('held_on');
            $table->string('place', 150)->nullable()->after('starts_at');
            $table->string('place_bn', 150)->nullable()->after('place');
            $table->text('agenda')->nullable()->after('place_bn');
            $table->text('agenda_bn')->nullable()->after('agenda');
            $table->boolean('open_to_members')->default(false)->after('agenda_bn');
            $table->text('minutes_bn')->nullable()->after('minutes');
            $table->json('decisions')->nullable()->after('minutes_bn');
            $table->json('decisions_bn')->nullable()->after('decisions');
            $table->unsignedSmallInteger('members_present')->nullable()->after('attendees');
            $table->timestamp('minutes_published_at')->nullable()->after('members_present');
            $table->foreignId('minutes_published_by')->nullable()->after('minutes_published_at')->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable()->after('minutes_published_by');
            $table->string('cancel_reason', 200)->nullable()->after('cancelled_at');
            $table->foreignId('created_by')->nullable()->after('cancel_reason')->constrained('users')->nullOnDelete();

            $table->index('starts_at');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropIndex(['starts_at']);
            $table->dropConstrainedForeignId('created_by');
            $table->dropConstrainedForeignId('minutes_published_by');
            $table->dropColumn([
                'title', 'title_bn', 'starts_at', 'place', 'place_bn', 'agenda', 'agenda_bn', 'open_to_members',
                'minutes_bn', 'decisions', 'decisions_bn', 'members_present', 'minutes_published_at',
                'cancelled_at', 'cancel_reason',
            ]);
        });
    }
};
