<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set once the row no longer names anybody: from then on nothing writes personal data on it
        Schema::table('gametables_participants', function (Blueprint $table): void {
            $table->dateTime('anonymized_at')->nullable();
        });

        Schema::table('gametables_game_masters', function (Blueprint $table): void {
            $table->dateTime('anonymized_at')->nullable();
        });

        // When it was cancelled, or completed or cancelled: what the guests' retention period counts
        // from. Null on rows closed before these existed, which count from their last change.
        Schema::table('gametables_tables', function (Blueprint $table): void {
            $table->dateTime('cancelled_at')->nullable();
            // When its time was last moved or its cancellation undone: a mistyped date that puts the
            // table in the past must not have its guests erased the same night
            $table->dateTime('rescheduled_at')->nullable();
        });

        Schema::table('gametables_campaigns', function (Blueprint $table): void {
            $table->dateTime('ended_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gametables_campaigns', function (Blueprint $table): void {
            $table->dropColumn('ended_at');
        });

        Schema::table('gametables_tables', function (Blueprint $table): void {
            $table->dropColumn(['cancelled_at', 'rescheduled_at']);
        });

        Schema::table('gametables_game_masters', function (Blueprint $table): void {
            $table->dropColumn('anonymized_at');
        });

        Schema::table('gametables_participants', function (Blueprint $table): void {
            $table->dropColumn('anonymized_at');
        });
    }
};
