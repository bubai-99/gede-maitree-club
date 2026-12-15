<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AGM voting with a secret ballot, one vote per member family.
 *
 * Who voted (poll_ballots) and what was chosen (poll_tallies: only a count per option) are
 * kept apart, so not even the database can say which family chose what. The first-cut
 * poll_votes table (a row per member with their choice) was never used and is dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('polls', function (Blueprint $table) {
            $table->text('details')->nullable()->after('question_bn');
            $table->text('details_bn')->nullable()->after('details');
            $table->timestamp('opens_at')->nullable()->after('options');
            $table->timestamp('closed_at')->nullable()->after('closes_at');
            $table->foreignId('created_by')->nullable()->after('closed_at')->constrained('users')->nullOnDelete();
            $table->foreignId('closed_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
        });

        Schema::dropIfExists('poll_votes');

        Schema::create('poll_ballots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('family_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['poll_id', 'family_id']);
        });

        Schema::create('poll_tallies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->string('choice', 40);
            $table->unsignedInteger('votes')->default(0);

            $table->unique(['poll_id', 'choice']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('poll_tallies');
        Schema::dropIfExists('poll_ballots');

        Schema::create('poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('choice');
            $table->timestamps();

            $table->unique(['poll_id', 'member_id']);
        });

        Schema::table('polls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn(['details', 'details_bn', 'opens_at', 'closed_at']);
        });
    }
};
