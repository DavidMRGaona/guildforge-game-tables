<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // On the row of an erased guest who still counts in the event through another registration. A yes
        // or no, never which one. False on the ones erased before it existed: nobody can tell any more
        Schema::table('gametables_participants', function (Blueprint $table): void {
            $table->boolean('counted_elsewhere')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('gametables_participants', function (Blueprint $table): void {
            $table->dropColumn('counted_elsewhere');
        });
    }
};
