<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use Modules\GameTables\Application\Services\GameMasterServiceInterface;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Infrastructure\Activity\AnnouncesActivityChanges;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameMasterModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\PersonalData\ActivityLocks;

/**
 * Service for managing game masters with unified inheritance support.
 */
final readonly class GameMasterService implements GameMasterServiceInterface
{
    public function __construct(private PlayedSessionDirection $played) {}

    public function addToCampaign(string $campaignId, array $data, int $sortOrder = 0, bool $alsoPlayed = false): GameMasterModel
    {
        return DB::transaction(function () use ($campaignId, $data, $sortOrder, $alsoPlayed): GameMasterModel {
            $gameMaster = $this->findOrCreateGameMaster($data);

            $campaign = CampaignModel::findOrFail($campaignId);

            // Attach to campaign if not already attached
            if (! $campaign->gameMasters()->where('gametables_game_masters.id', $gameMaster->id)->exists()) {
                if (! $alsoPlayed) {
                    $this->played->beforeChanging($campaignId);
                }

                $campaign->gameMasters()->attach($gameMaster->id, [
                    'sort_order' => $sortOrder,
                ]);
            } else {
                // Update sort order if already attached
                $campaign->gameMasters()->updateExistingPivot($gameMaster->id, [
                    'sort_order' => $sortOrder,
                ]);
            }

            return $gameMaster;
        });
    }

    public function addToTable(string $gameTableId, array $data, int $sortOrder = 0): GameMasterModel
    {
        $gameMaster = $this->findOrCreateGameMaster($data);

        $gameTable = GameTableModel::findOrFail($gameTableId);

        // Attach as local GM if not already attached
        if (! $gameTable->gameMasters()->where('gametables_game_masters.id', $gameMaster->id)->exists()) {
            $gameTable->gameMasters()->attach($gameMaster->id, [
                'source' => 'local',
                'excluded' => false,
                'sort_order' => $sortOrder,
            ]);
        } else {
            // Update if already attached
            $gameTable->gameMasters()->updateExistingPivot($gameMaster->id, [
                'source' => 'local',
                'excluded' => false,
                'sort_order' => $sortOrder,
            ]);
        }

        AnnouncesActivityChanges::tableDirectionChanged($gameTableId);

        return $gameMaster;
    }

    public function excludeFromTable(string $gameTableId, string $gameMasterId): void
    {
        $gameTable = GameTableModel::findOrFail($gameTableId);
        GameMasterModel::findOrFail($gameMasterId);

        if ($this->isExcluded($gameTableId, $gameMasterId)) {
            return;
        }

        // Check if already in pivot table
        if ($gameTable->gameMasters()->where('gametables_game_masters.id', $gameMasterId)->exists()) {
            $gameTable->gameMasters()->updateExistingPivot($gameMasterId, [
                'excluded' => true,
            ]);
        } else {
            // Add to pivot with excluded = true
            $gameTable->gameMasters()->attach($gameMasterId, [
                'source' => 'inherited',
                'excluded' => true,
                'sort_order' => 0,
            ]);
        }

        AnnouncesActivityChanges::tableDirectionChanged($gameTableId);
    }

    public function includeInTable(string $gameTableId, string $gameMasterId): void
    {
        // Every save of the form brings in the ones that were never out
        if (! $this->isExcluded($gameTableId, $gameMasterId)) {
            return;
        }

        GameTableModel::findOrFail($gameTableId)->gameMasters()->updateExistingPivot($gameMasterId, [
            'excluded' => false,
        ]);

        AnnouncesActivityChanges::tableDirectionChanged($gameTableId);
    }

    public function isInherited(string $gameTableId, string $gameMasterId): bool
    {
        $gameTable = GameTableModel::findOrFail($gameTableId);

        // If the table has no campaign, nothing can be inherited
        if ($gameTable->campaign_id === null) {
            return false;
        }

        // Check if the GM is associated with the campaign
        $campaign = $gameTable->campaign;

        return $campaign !== null &&
            $campaign->gameMasters()->where('gametables_game_masters.id', $gameMasterId)->exists();
    }

    public function isExcluded(string $gameTableId, string $gameMasterId): bool
    {
        $gameTable = GameTableModel::findOrFail($gameTableId);

        $pivot = $gameTable->gameMasters()
            ->where('gametables_game_masters.id', $gameMasterId)
            ->first();

        return $pivot !== null && (bool) $pivot->pivot->getAttribute('excluded');
    }

    public function removeFromCampaign(string $campaignId, string $gameMasterId, bool $alsoPlayed = false): void
    {
        DB::transaction(function () use ($campaignId, $gameMasterId, $alsoPlayed): void {
            $campaign = CampaignModel::findOrFail($campaignId);

            if (! $alsoPlayed && $campaign->gameMasters()->where('gametables_game_masters.id', $gameMasterId)->exists()) {
                $this->played->beforeChanging($campaignId);
            }

            $campaign->gameMasters()->detach($gameMasterId);

            $this->cleanupIfOrphaned($gameMasterId);
        });
    }

    public function removeFromTable(string $gameTableId, string $gameMasterId): void
    {
        $gameTable = GameTableModel::findOrFail($gameTableId);
        $gameTable->gameMasters()->detach($gameMasterId);

        AnnouncesActivityChanges::tableDirectionChanged($gameTableId);
        $this->cleanupIfOrphaned($gameMasterId);
    }

    public function update(string $gameMasterId, array $data): GameMasterModel
    {
        $gameMaster = GameMasterModel::findOrFail($gameMasterId);

        // The record is shared by everything they direct, what was played included
        if (array_key_exists('user_id', $data) && $this->namesAnotherAccount($gameMaster, $data)) {
            throw new LogicException('Another account takes the place of a director with a record of its own');
        }

        $fillableData = array_filter($data, fn ($key) => in_array($key, [
            'user_id',
            'first_name',
            'last_name',
            'email',
            'phone',
            'role',
            'custom_title',
            'notify_by_email',
            'is_name_public',
            'notes',
        ]), ARRAY_FILTER_USE_KEY);

        // Handle role enum
        if (isset($fillableData['role']) && is_string($fillableData['role'])) {
            $fillableData['role'] = GameMasterRole::from($fillableData['role']);
        }

        $gameMaster->fill($fillableData);
        $gameMaster->save();

        return $gameMaster->refresh();
    }

    public function syncCampaignGameMasters(string $campaignId, array $gameMastersData, bool $alsoPlayed = false): void
    {
        DB::transaction(fn () => $this->syncCampaign($campaignId, $gameMastersData, $alsoPlayed));
    }

    /**
     * @param  array<int, array<string, mixed>>  $gameMastersData
     */
    private function syncCampaign(string $campaignId, array $gameMastersData, bool $alsoPlayed): void
    {
        // Two people saving at once: the second one starts from what the first one left
        $campaign = CampaignModel::query()->whereKey($campaignId)->lock(ActivityLocks::TO_WRITE)->firstOrFail();
        $existingIds = $campaign->gameMasters()->pluck('gametables_game_masters.id')->toArray();
        $newIds = [];

        foreach ($gameMastersData as $index => $gmData) {
            // Skip if no user_id or external name
            if (empty($gmData['user_id']) && empty($gmData['first_name']) && empty($gmData['email'])) {
                continue;
            }

            $rowOf = $gmData['id'] ?? null;
            $gmData = $this->withoutTheRecordOfAnother($gmData, $existingIds);

            // If GM has an existing ID, update it
            if (! empty($gmData['id']) && in_array($gmData['id'], $existingIds, true)) {
                $this->update($gmData['id'], $gmData);
                $campaign->gameMasters()->updateExistingPivot($gmData['id'], ['sort_order' => $index]);
                $newIds[] = $gmData['id'];
            } else {
                // Create new GM
                $gameMaster = $this->addToCampaign($campaignId, $gmData, $index, $alsoPlayed);
                $newIds[] = $gameMaster->id;

                if (is_string($rowOf) && ! isset($gmData['id'])) {
                    $this->handOverExclusions($campaignId, $rowOf, $gameMaster);
                }
            }
        }

        // Remove GMs that are no longer in the list
        $toRemove = array_diff($existingIds, $newIds);
        foreach ($toRemove as $gmId) {
            $this->removeFromCampaign($campaignId, $gmId, $alsoPlayed);
        }
    }

    public function syncTableGameMasters(string $gameTableId, array $gameMastersData, array $takenOff = []): void
    {
        $gameTable = GameTableModel::findOrFail($gameTableId);

        // Get existing local GMs for this table
        $existingLocalGms = $gameTable->gameMasters()
            ->wherePivot('source', 'local')
            ->pluck('gametables_game_masters.id')
            ->toArray();

        // A played session that stopped following its campaign wrote down everybody who directed it: whoever was
        // taken off the form goes, unless they direct the campaign it is still on
        if ($takenOff !== [] && $gameTable->keeps_direction) {
            $directing = $gameTable->campaign?->gameMasters()->pluck('gametables_game_masters.id')->all() ?? [];

            foreach ($gameTable->gameMasters()->wherePivot('source', GameTableModel::KEPT)->whereKey(array_diff($takenOff, $directing))->pluck('gametables_game_masters.id') as $gmId) {
                $this->removeFromTable($gameTableId, (string) $gmId);
            }
        }

        // Get campaign GM IDs if linked to campaign: the ones a played session keeps, when it does
        $campaignGmIds = [];
        if ($gameTable->keeps_direction) {
            $campaignGmIds = $gameTable->gameMasters()
                ->wherePivot('source', GameTableModel::KEPT)
                ->pluck('gametables_game_masters.id')
                ->toArray();
        } elseif ($gameTable->campaign_id !== null && $gameTable->campaign !== null) {
            $campaignGmIds = $gameTable->campaign->gameMasters()
                ->pluck('gametables_game_masters.id')
                ->toArray();
        }

        $newLocalIds = [];
        $includedInheritedIds = [];

        foreach ($gameMastersData as $index => $gmData) {
            // Skip if marked as excluded
            if (! empty($gmData['excluded'])) {
                if (! empty($gmData['id']) && in_array($gmData['id'], $campaignGmIds, true)) {
                    $this->excludeFromTable($gameTableId, $gmData['id']);
                }

                continue;
            }

            // Check if this is an inherited GM (from campaign): the form sends its id, since what it shows of them is disabled
            if (! empty($gmData['id']) && in_array($gmData['id'], $campaignGmIds, true)) {
                // Inherited GM - just make sure it's not excluded
                $this->includeInTable($gameTableId, $gmData['id']);
                $includedInheritedIds[] = $gmData['id'];

                // Off the campaign, this form is where staff can still hide or show their name
                if ($gameTable->keeps_direction && array_key_exists('is_name_public', $gmData)) {
                    $this->update($gmData['id'], ['is_name_public' => (bool) $gmData['is_name_public']]);
                }

                continue;
            }

            // Skip if no user_id or external name
            if (empty($gmData['user_id']) && empty($gmData['first_name']) && empty($gmData['email'])) {
                continue;
            }

            $gmData = $this->withoutTheRecordOfAnother($gmData, $existingLocalGms);

            // Check if it's an existing local GM
            if (! empty($gmData['id']) && in_array($gmData['id'], $existingLocalGms, true)) {
                // Update existing local GM
                $this->update($gmData['id'], $gmData);
                $gameTable->gameMasters()->updateExistingPivot($gmData['id'], ['sort_order' => $index]);
                $newLocalIds[] = $gmData['id'];
            } else {
                // Create new local GM
                $gameMaster = $this->addToTable($gameTableId, $gmData, $index);
                $newLocalIds[] = $gameMaster->id;
            }
        }

        // Remove local GMs that are no longer in the list
        $toRemove = array_diff($existingLocalGms, $newLocalIds);
        foreach ($toRemove as $gmId) {
            $this->removeFromTable($gameTableId, $gmId);
        }

        // Mark inherited GMs as excluded if they were removed from the form data
        foreach ($campaignGmIds as $campaignGmId) {
            if (! in_array($campaignGmId, $includedInheritedIds, true)) {
                $wasExplicitlyExcluded = array_any($gameMastersData, fn ($gmData) => ($gmData['id'] ?? null) === $campaignGmId && ! empty($gmData['excluded']));
                // If not in included list and not explicitly marked, it might have been removed
                // Only exclude if it was in the original form but removed
                if (! $wasExplicitlyExcluded) {
                    // Don't auto-exclude - let the form handle explicit exclusions
                    // This preserves inherited GMs by default
                }
            }
        }
    }

    /**
     * The row of a director with somebody else on it: that person gets a record of their own, and the one
     * of the director stays as it is wherever else it is written.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $ownIds  the records already on the campaign or table
     * @return array<string, mixed>
     */
    private function withoutTheRecordOfAnother(array $data, array $ownIds): array
    {
        if (empty($data['id']) || ! in_array($data['id'], $ownIds, true)) {
            return $data;
        }

        $record = GameMasterModel::query()->find((string) $data['id']);

        if ($record !== null && ($this->namesAnotherAccount($record, $data) || $this->namesAnotherExternal($record, $data))) {
            unset($data['id']);
        }

        return $data;
    }

    /**
     * Without an account nothing tells for sure a name put right from somebody else, so whoever is written
     * on the row stays out of the sessions it was out of. Another account is another person: they start afresh.
     */
    private function handOverExclusions(string $campaignId, string $fromId, GameMasterModel $to): void
    {
        if ($to->user_id !== null || GameMasterModel::query()->whereKey($fromId)->whereNull('user_id')->doesntExist()) {
            return;
        }

        $rows = static fn (string $source): QueryBuilder => DB::table('gametables_table_gm')
            ->where('game_master_id', $fromId)
            ->where('source', $source)
            ->where('excluded', true)
            ->whereIn('game_table_id', GameTableModel::query()->select('id')->where('campaign_id', $campaignId)->toBase());

        // A played session goes on saying whom it was left without, and whoever manages it now is somebody else
        $played = $rows(GameTableModel::KEPT)->orderBy('game_table_id')->pluck('game_table_id');
        DB::table('gametables_table_gm')->insert($played->map(static fn (string $tableId): array => [
            'game_table_id' => $tableId,
            'game_master_id' => $to->id,
            'source' => 'inherited',
            'excluded' => true,
            'sort_order' => 0,
            'created_at' => $to->created_at,
            'updated_at' => $to->created_at,
        ])->all());

        // Moved, not copied: a row left behind would keep the data of somebody who directs nothing
        $rows('inherited')->update(['game_master_id' => $to->id]);
    }

    /**
     * An account in the place of another one, or of somebody without one, or the other way round.
     *
     * @param  array<string, mixed>  $data
     */
    private function namesAnotherAccount(GameMasterModel $record, array $data): bool
    {
        return (string) ($data['user_id'] ?? '') !== (string) $record->user_id;
    }

    /**
     * Without an account only what is written tells a correction from somebody else. The same address is the
     * same person. With another address the whole name has to be the same, and without one to compare, the
     * first name and whichever surnames are written. The data of an erased one is not read at all.
     *
     * @param  array<string, mixed>  $data
     */
    private function namesAnotherExternal(GameMasterModel $record, array $data): bool
    {
        if ($record->user_id !== null || $record->isAnonymized()) {
            return false;
        }

        $plain = static fn (mixed $text): string => Str::lower(Str::ascii(Str::squish(is_string($text) ? $text : '')));
        [$emailBefore, $emailNow] = [$plain($record->email), $plain($data['email'] ?? null)];
        [$surnameBefore, $surnameNow] = [$plain($record->last_name), $plain($data['last_name'] ?? null)];
        $bothHaveEmail = $emailBefore !== '' && $emailNow !== '';

        if ($bothHaveEmail && $emailBefore === $emailNow) {
            return false;
        }

        $sameSurname = $surnameBefore === $surnameNow
            || (! $bothHaveEmail && ($surnameBefore === '' || $surnameNow === ''));

        return ! $sameSurname || $plain($record->first_name) !== $plain($data['first_name'] ?? null);
    }

    /**
     * Find an existing game master or create a new one.
     *
     * @param  array<string, mixed>  $data
     */
    private function findOrCreateGameMaster(array $data): GameMasterModel
    {
        // Prepare attributes
        $role = $data['role'] ?? GameMasterRole::Main->value;
        if (is_string($role)) {
            $role = GameMasterRole::from($role);
        }

        $attributes = [
            'user_id' => $data['user_id'] ?? null,
            'first_name' => $data['first_name'] ?? null,
            'last_name' => $data['last_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'role' => $role,
            'custom_title' => $data['custom_title'] ?? null,
            'notify_by_email' => $data['notify_by_email'] ?? true,
            'is_name_public' => $data['is_name_public'] ?? true,
            'notes' => $data['notes'] ?? null,
        ];

        // If an ID is provided and exists, return that GM
        if (! empty($data['id'])) {
            $existing = GameMasterModel::query()->find((string) $data['id']);
            if ($existing !== null) {
                return $existing;
            }
        }

        // Try to find existing GM by user_id if provided
        if (! empty($attributes['user_id'])) {
            $existing = GameMasterModel::where('user_id', $attributes['user_id'])
                ->where('role', $attributes['role'])
                ->first();

            if ($existing !== null) {
                // The person's record is shared by their tables: a phone typed now is kept, a blank one changes nothing
                if (is_string($attributes['phone']) && $attributes['phone'] !== '' && $attributes['phone'] !== $existing->phone) {
                    $existing->update(['phone' => $attributes['phone']]);
                }

                return $existing;
            }
        }

        // Create new GM
        return GameMasterModel::create(array_merge(['id' => Str::uuid()->toString()], $attributes));
    }

    /**
     * Delete a game master if they have no campaign or table associations.
     */
    private function cleanupIfOrphaned(string $gameMasterId): void
    {
        $gameMaster = GameMasterModel::find($gameMasterId);
        if ($gameMaster === null) {
            return;
        }

        $hasCampaigns = $gameMaster->campaigns()->exists();
        $hasTables = $gameMaster->gameTables()->exists();

        if (! $hasCampaigns && ! $hasTables) {
            $gameMaster->delete();
        }
    }
}
