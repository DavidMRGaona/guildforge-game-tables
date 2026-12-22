<?php

declare(strict_types=1);

namespace Modules\GameTables\Tests\Support;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Str;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameSystemModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;

/**
 * Tables, campaigns, directors and registrations written straight to the database.
 */
trait BuildsTablesAndCampaigns
{
    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeTable(array $overrides = []): GameTableModel
    {
        $id = (string) Str::uuid();

        return GameTableModel::query()->create([
            'id' => $id,
            'game_system_id' => $this->systemId(),
            'created_by' => $overrides['created_by'] ?? $this->staffId(),
            'title' => 'Mesa '.$id,
            'slug' => 'mesa-'.$id,
            'starts_at' => now()->addWeek(),
            'duration_minutes' => 240,
            'table_type' => 'one_shot',
            'table_format' => 'in_person',
            'status' => 'scheduled',
            'min_players' => 1,
            'max_players' => 5,
            'max_spectators' => 0,
            'language' => 'es',
            'registration_type' => 'everyone',
            'auto_confirm' => true,
            'is_published' => true,
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeCampaign(array $overrides = []): CampaignModel
    {
        $id = (string) Str::uuid();

        return CampaignModel::query()->create([
            'id' => $id,
            'game_system_id' => $this->systemId(),
            'created_by' => $overrides['created_by'] ?? $this->staffId(),
            'title' => 'Campaña '.$id,
            'slug' => 'campana-'.$id,
            'status' => 'active',
            'is_published' => true,
            ...$overrides,
        ]);
    }

    /**
     * A guest unless `user_id` says otherwise.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeParticipant(GameTableModel $table, array $overrides = []): ParticipantModel
    {
        return ParticipantModel::query()->create([
            'id' => (string) Str::uuid(),
            'game_table_id' => $table->id,
            'role' => 'player',
            'status' => 'confirmed',
            'confirmed_at' => now(),
            'email_confirmed_at' => now(),
            ...$overrides,
        ]);
    }

    /**
     * An external director unless `user_id` says otherwise, attached to nothing.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeDirector(array $overrides = []): GameMasterModel
    {
        return GameMasterModel::query()->create([
            'id' => (string) Str::uuid(),
            'role' => 'main',
            'notify_by_email' => true,
            'is_name_public' => true,
            ...$overrides,
        ]);
    }

    /** On it for years unless `$since` says otherwise: how long counts for the retention period */
    protected function directTable(GameMasterModel $director, GameTableModel $table, string $since = '2020-01-01 10:00:00'): void
    {
        $table->gameMasters()->attach($director->id, ['source' => 'local', 'excluded' => false, 'sort_order' => 0, 'created_at' => $since]);
    }

    protected function directCampaign(GameMasterModel $director, CampaignModel $campaign, string $since = '2020-01-01 10:00:00'): void
    {
        $campaign->gameMasters()->attach($director->id, ['sort_order' => 0, 'created_at' => $since]);
    }

    private function systemId(): string
    {
        $system = GameSystemModel::query()->firstOrCreate(
            ['slug' => 'sistema-de-prueba'],
            ['id' => (string) Str::uuid(), 'name' => 'Sistema de prueba', 'is_active' => true],
        );

        return $system->id;
    }

    private function staffId(): string
    {
        $staff = UserModel::query()->where('email', 'staff@example.test')->first()
            ?? UserModel::factory()->create(['name' => 'Organización', 'display_name' => 'Organización', 'email' => 'staff@example.test']);

        return (string) $staff->id;
    }
}
