<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * «Información para los inscritos» of each table and campaign (game-tables#376): stored as written,
 * drawn by the core's ParticipantInformation. A campaign session uses its campaign's text.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gametables_tables', function (Blueprint $table): void {
            $table->text('participant_information')->nullable();
        });

        Schema::table('gametables_campaigns', function (Blueprint $table): void {
            $table->text('participant_information')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gametables_tables', function (Blueprint $table): void {
            $table->dropColumn('participant_information');
        });

        Schema::table('gametables_campaigns', function (Blueprint $table): void {
            $table->dropColumn('participant_information');
        });
    }
};
