<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\Concerns\HasGameMasterAttributes;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\Concerns\StaysAnonymized;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Pivots\CampaignGameMasterPivot;

/**
 * @property string $id
 * @property string|null $user_id
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $email
 * @property string|null $phone
 * @property GameMasterRole $role
 * @property string|null $custom_title
 * @property bool $notify_by_email
 * @property bool $is_name_public
 * @property string|null $notes
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read UserModel|null $user
 * @property-read Collection<int, CampaignModel> $campaigns
 * @property-read Collection<int, GameTableModel> $gameTables
 */
final class GameMasterModel extends Model
{
    use HasGameMasterAttributes;
    use HasUuids;
    use StaysAnonymized;
    use StoresInstantsInStorageTimezone;

    protected $table = 'gametables_game_masters';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['anonymized_at' => 'datetime'];
    }

    public static function personalColumns(): array
    {
        return ['first_name', 'last_name', 'email', 'phone', 'custom_title', 'notes'];
    }

    /**
     * Staff gave the place of an erased external director to an account: its data starts from here.
     */
    protected function startsOver(): bool
    {
        if ($this->user_id === null || $this->user_id === $this->getRawOriginal('user_id')) {
            return false;
        }

        $this->anonymized_at = null;
        $this->first_name = null;

        return true;
    }

    /**
     * @return BelongsToMany<CampaignModel, $this, CampaignGameMasterPivot>
     */
    public function campaigns(): BelongsToMany
    {
        return $this->belongsToMany(
            CampaignModel::class,
            'gametables_campaign_gm',
            'game_master_id',
            'campaign_id',
        )->using(CampaignGameMasterPivot::class)->withPivot('sort_order')->withTimestamps();
    }

    /**
     * @return BelongsToMany<GameTableModel, $this>
     */
    public function gameTables(): BelongsToMany
    {
        return $this->belongsToMany(
            GameTableModel::class,
            'gametables_table_gm',
            'game_master_id',
            'game_table_id',
        )->withPivot('source', 'excluded', 'sort_order')->withTimestamps();
    }

    /**
     * The game masters linked to an account and, with `$namePublic` set, whose «Nombre público» is that.
     * The director half of GameTableModel::scopeDirectedBy(), also for campaigns' directors.
     *
     * @param  Builder<GameMasterModel>  $query
     * @return Builder<GameMasterModel>
     */
    public function scopeLinkedTo(Builder $query, string $userId, ?bool $namePublic = null): Builder
    {
        $query->where('gametables_game_masters.user_id', $userId);

        if ($namePublic !== null) {
            $query->where('gametables_game_masters.is_name_public', $namePublic);
        }

        return $query;
    }
}
