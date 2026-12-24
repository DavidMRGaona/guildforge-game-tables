<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // On the records left by an account deleted for good, the same random value on all of them: they
        // had an account, and they were one person. It is not worked out from the account nor kept anywhere else
        Schema::table('gametables_game_masters', function (Blueprint $table): void {
            $table->uuid('deleted_account_key')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('gametables_game_masters', function (Blueprint $table): void {
            $table->dropColumn('deleted_account_key');
        });
    }
};
