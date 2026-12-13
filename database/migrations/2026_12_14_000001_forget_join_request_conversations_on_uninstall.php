<?php

declare(strict_types=1);

use App\Application\Messaging\Services\ConversationServiceInterface;
use Illuminate\Database\Migrations\Migration;

/**
 * The conversations about join requests live in the core (game-tables#360). Nothing to create; when
 * the module is uninstalled with its data, its migrations are rolled back and this one takes those
 * conversations with the requests they were about.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Nothing: the core keeps the conversations
    }

    public function down(): void
    {
        app(ConversationServiceInterface::class)->forgetType('game-tables.join-request');
    }
};
