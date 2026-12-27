<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A played session that no longer follows its campaign's direction: who directed it is on its own
        // rows, or on none when nobody was written down
        Schema::table('gametables_tables', function (Blueprint $table): void {
            $table->boolean('keeps_direction')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('gametables_tables', function (Blueprint $table): void {
            $table->dropColumn('keeps_direction');
        });
    }
};
