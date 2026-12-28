<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\DeletesCloudinaryImages;
use App\Infrastructure\Persistence\Eloquent\Concerns\HasSlug;
use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\GameTables\Domain\Enums\CharacterCreation;
use Modules\GameTables\Domain\Enums\ExperienceLevel;
use Modules\GameTables\Domain\Enums\FrontendCreationStatus;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Domain\Enums\RegistrationType;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Domain\Enums\TableStatus;
use Modules\GameTables\Domain\Enums\TableType;
use Modules\GameTables\Domain\Enums\Tone;
use Modules\GameTables\Infrastructure\PersonalData\NamedParticipants;
use Modules\GameTables\Infrastructure\Services\DirectorsByPerson;
use Modules\GameTables\Infrastructure\Services\PlayedSessionDirection;

/**
 * @property string $id
 * @property string $game_system_id
 * @property string|null $campaign_id
 * @property string|null $event_id
 * @property string $created_by
 * @property string $title
 * @property string|null $slug
 * @property Carbon $starts_at
 * @property int $duration_minutes
 * @property TableType $table_type
 * @property TableFormat $table_format
 * @property TableStatus $status
 * @property int $min_players
 * @property int $max_players
 * @property int $max_spectators
 * @property string|null $synopsis
 * @property string|null $location
 * @property string|null $online_url
 * @property int|null $minimum_age
 * @property string $language
 * @property array<string>|null $genres
 * @property Tone|null $tone
 * @property ExperienceLevel|null $experience_level
 * @property CharacterCreation|null $character_creation
 * @property array<string>|null $safety_tools
 * @property array<string>|null $custom_warnings
 * @property RegistrationType $registration_type
 * @property int $members_early_access_days
 * @property Carbon|null $registration_opens_at
 * @property Carbon|null $registration_closes_at
 * @property bool $auto_confirm
 * @property bool $accepts_registrations_in_progress
 * @property bool $delegates_registrations
 * @property bool $is_published
 * @property Carbon|null $published_at
 * @property string|null $notes
 * @property string|null $participant_information
 * @property string|null $notification_email
 * @property string|null $image_public_id
 * @property FrontendCreationStatus|null $frontend_creation_status
 * @property string|null $moderation_notes
 * @property bool $keeps_direction a played session that no longer follows its campaign's direction (PlayedSessionDirection)
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $rescheduled_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class GameTableModel extends Model
{
    use DeletesCloudinaryImages;
    use HasSlug;
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    /** A game master added to the table itself */
    public const string LOCAL = 'local';

    /** One the played session keeps: whoever directed its campaign in its day */
    public const string KEPT = 'kept';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['keeps_direction' => false];

    /**
     * @var array<string>
     */
    protected array $cloudinaryImageFields = ['image_public_id'];

    protected $table = 'gametables_tables';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'game_system_id',
        'campaign_id',
        'event_id',
        'created_by',
        'title',
        'slug',
        'starts_at',
        'duration_minutes',
        'table_type',
        'table_format',
        'status',
        'min_players',
        'max_players',
        'max_spectators',
        'synopsis',
        'location',
        'online_url',
        'minimum_age',
        'language',
        'genres',
        'tone',
        'experience_level',
        'character_creation',
        'safety_tools',
        'custom_warnings',
        'registration_type',
        'members_early_access_days',
        'registration_opens_at',
        'registration_closes_at',
        'auto_confirm',
        'accepts_registrations_in_progress',
        'delegates_registrations',
        'is_published',
        'published_at',
        'notes',
        'notification_email',
        // «Información para los inscritos» (game-tables#376): kept out of the domain entity, so saving it never races another save
        'participant_information',
        'image_public_id',
        'frontend_creation_status',
        'moderation_notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'duration_minutes' => 'integer',
            'table_type' => TableType::class,
            'table_format' => TableFormat::class,
            'status' => TableStatus::class,
            'min_players' => 'integer',
            'max_players' => 'integer',
            'max_spectators' => 'integer',
            'minimum_age' => 'integer',
            'genres' => 'array',
            'tone' => Tone::class,
            'experience_level' => ExperienceLevel::class,
            'character_creation' => CharacterCreation::class,
            'safety_tools' => 'array',
            'custom_warnings' => 'array',
            'registration_type' => RegistrationType::class,
            'members_early_access_days' => 'integer',
            'registration_opens_at' => 'datetime',
            'registration_closes_at' => 'datetime',
            'auto_confirm' => 'boolean',
            'accepts_registrations_in_progress' => 'boolean',
            'delegates_registrations' => 'boolean',
            'is_published' => 'boolean',
            'keeps_direction' => 'boolean',
            'published_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'rescheduled_at' => 'datetime',
            'frontend_creation_status' => FrontendCreationStatus::class,
        ];
    }

    protected static function booted(): void
    {
        // Whatever saves the status or the time, the moments the guests' retention period counts from
        // stay with them
        self::saving(static function (self $table): void {
            $cancellationUndone = $table->isDirty('status') && $table->getRawOriginal('status') === TableStatus::Cancelled->value;

            if ($table->exists && ($cancellationUndone || $table->isDirty(['starts_at', 'duration_minutes']))) {
                $table->rescheduled_at = Carbon::now();
            }

            if ($table->exists) {
                self::keepTheDirectionOnLeaving($table);
            }

            if ($table->isDirty('status')) {
                $table->cancelled_at = $table->status === TableStatus::Cancelled ? Carbon::now() : null;
            }
        });
    }

    /**
     * Taken out of its campaign, a played session keeps whoever directed it, also when it is completed by
     * the same save. Moved to another one it goes
     * on following, since a played session is only moved to put it where it belongs. What a change of
     * direction wrote on it stays whatever happens to it later, being opened again included.
     */
    private static function keepTheDirectionOnLeaving(self $table): void
    {
        $played = $table->status === TableStatus::Completed || $table->getRawOriginal('status') === TableStatus::Completed->value;

        if ($played && $table->isDirty('campaign_id') && $table->campaign_id === null) {
            app(PlayedSessionDirection::class)->beforeLeaving($table->id, (string) $table->getRawOriginal('campaign_id'));
            $table->keeps_direction = true;
        }
    }

    /**
     * The database takes its registrations with it, unseen: the notices that name them go here, or
     * nothing does.
     */
    public function delete(): ?bool
    {
        return DB::transaction(function (): ?bool {
            self::query()->whereKey($this->id)->lockForUpdate()->value('id');
            /** @var list<string> $participants */
            $participants = $this->participants()->pluck('id')->all();
            $deleted = parent::delete();
            app(NamedParticipants::class)->forget($participants);

            return $deleted;
        });
    }

    /**
     * @return BelongsTo<GameSystemModel, $this>
     */
    public function gameSystem(): BelongsTo
    {
        return $this->belongsTo(GameSystemModel::class, 'game_system_id');
    }

    /**
     * @return BelongsTo<CampaignModel, $this>
     */
    public function campaign(): BelongsTo
    {
        return $this->belongsTo(CampaignModel::class, 'campaign_id');
    }

    /**
     * @return BelongsTo<EventModel, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(EventModel::class, 'event_id');
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'created_by');
    }

    /**
     * @return BelongsToMany<ContentWarningModel, $this>
     */
    public function contentWarnings(): BelongsToMany
    {
        return $this->belongsToMany(
            ContentWarningModel::class,
            'gametables_table_content_warnings',
            'game_table_id',
            'content_warning_id',
        );
    }

    /**
     * @return HasMany<ParticipantModel, $this>
     */
    public function participants(): HasMany
    {
        return $this->hasMany(ParticipantModel::class, 'game_table_id');
    }

    /**
     * @return HasMany<ParticipantStatusLogModel, $this>
     */
    public function statusLog(): HasMany
    {
        return $this->hasMany(ParticipantStatusLogModel::class, 'game_table_id');
    }

    /**
     * Get all game masters directly associated with this table (both inherited and local).
     *
     * @return BelongsToMany<GameMasterModel, $this>
     */
    public function gameMasters(): BelongsToMany
    {
        return $this->belongsToMany(
            GameMasterModel::class,
            'gametables_table_gm',
            'game_table_id',
            'game_master_id',
        )->withPivot('source', 'excluded', 'sort_order')->withTimestamps()->orderByPivot('sort_order');
    }

    /**
     * Get only local game masters (added directly to this table).
     *
     * @return BelongsToMany<GameMasterModel, $this>
     */
    public function localGameMasters(): BelongsToMany
    {
        return $this->belongsToMany(
            GameMasterModel::class,
            'gametables_table_gm',
            'game_table_id',
            'game_master_id',
        )->withPivot('source', 'excluded', 'sort_order')
            ->withTimestamps()
            ->wherePivot('source', self::LOCAL)
            ->wherePivot('excluded', false)
            ->orderByPivot('sort_order');
    }

    /**
     * Whoever directed the campaign when this session was played, once it stopped following it. They count
     * only while the session keeps its direction, and only to say who directed it.
     *
     * @return BelongsToMany<GameMasterModel, $this>
     */
    public function keptGameMasters(): BelongsToMany
    {
        return $this->belongsToMany(
            GameMasterModel::class,
            'gametables_table_gm',
            'game_table_id',
            'game_master_id',
        )->withPivot('source', 'excluded', 'sort_order')
            ->withTimestamps()
            ->wherePivot('source', self::KEPT)
            ->wherePivot('excluded', false)
            ->orderByPivot('sort_order');
    }

    /**
     * Get inherited game masters that have been excluded from this table.
     *
     * @return BelongsToMany<GameMasterModel, $this>
     */
    public function excludedGameMasters(): BelongsToMany
    {
        return $this->belongsToMany(
            GameMasterModel::class,
            'gametables_table_gm',
            'game_table_id',
            'game_master_id',
        )->withPivot('source', 'excluded', 'sort_order')
            ->withTimestamps()
            ->wherePivot('excluded', true);
    }

    /**
     * Who directs this table, or directed it if it was played: whom its page, the reports and the
     * achievements name. Read from the loaded relations only (no query). Same rule as effective_game_masters.
     *
     * @return list<GameMasterModel>
     */
    public function loadedEffectiveGameMasters(): array
    {
        $campaign = $this->campaign_id !== null && $this->relationLoaded('campaign') ? $this->campaign : null;

        return $this->directorsFrom($this->gameMasters, $campaign->gameMasters ?? [], $this->keeps_direction);
    }

    /**
     * The main game master a card or the table page names: the first main one among the effective game
     * masters (the table's own before the campaign's). Null without one.
     */
    public function loadedMainGameMaster(): ?GameMasterModel
    {
        foreach ($this->loadedEffectiveGameMasters() as $gameMaster) {
            if ($gameMaster->role === GameMasterRole::Main) {
                return $gameMaster;
            }
        }

        return null;
    }

    /**
     * Get the effective game masters for this table, read afresh: the table's own (local) game masters,
     * then those of its campaign, leaving out those excluded from this table. A played session that keeps
     * its direction has whoever directed the campaign in its day; any other session, whoever directs it now.
     *
     * Never to decide who may do something: that is managingGameMasters().
     *
     * @return Collection<int, GameMasterModel>
     */
    public function getEffectiveGameMastersAttribute(): Collection
    {
        return $this->directorsReadAfresh($this->keeps_direction);
    }

    /**
     * Who manages the table and hears about it now: its own game masters and whoever directs its campaign
     * today, leaving out those excluded from it. Whoever a played session only keeps has no say over it.
     *
     * @return Collection<int, GameMasterModel>
     */
    public function managingGameMasters(): Collection
    {
        return $this->directorsReadAfresh(false);
    }

    /**
     * @return Collection<int, GameMasterModel>
     */
    private function directorsReadAfresh(bool $keptOnes): Collection
    {
        $campaignGameMasters = $this->campaign_id !== null && ! $keptOnes
            ? ($this->campaign?->gameMasters()->get() ?? new Collection)
            : new Collection;

        return new Collection($this->directorsFrom($this->gameMasters()->get(), $campaignGameMasters, $keptOnes));
    }

    /**
     * The one rule for a table's game masters: its rows with source «local» that are not excluded, in
     * their order, then the campaign's not excluded from this table. The campaign's are the rows the
     * session keeps when it does, and whoever directs the campaign now otherwise. An inherited row only
     * records an exclusion: an inherited director counts while they direct the campaign, never through
     * that row. Somebody with two of these records is one director (DirectorsByPerson).
     *
     * @param  iterable<GameMasterModel>  $tableRows  The table's game master rows, with their pivot
     * @param  iterable<GameMasterModel>  $campaignGameMasters
     * @return list<GameMasterModel>
     */
    private function directorsFrom(iterable $tableRows, iterable $campaignGameMasters, bool $keptOnes): array
    {
        $own = [];
        $kept = [];
        $excludedIds = [];

        foreach ($tableRows as $gameMaster) {
            $pivot = $gameMaster->getRelation('pivot');

            if (! $pivot instanceof Pivot) {
                continue;
            }

            if ((bool) $pivot->getAttribute('excluded')) {
                $excludedIds[$gameMaster->id] = true;
            } elseif ($pivot->getAttribute('source') === self::LOCAL) {
                $own[$gameMaster->id] = $gameMaster;
            } elseif ($pivot->getAttribute('source') === self::KEPT) {
                $kept[$gameMaster->id] = $gameMaster;
            }
        }

        foreach ($keptOnes ? $kept : $campaignGameMasters as $gameMaster) {
            if (! isset($excludedIds[$gameMaster->id]) && ! isset($own[$gameMaster->id])) {
                $own[$gameMaster->id] = $gameMaster;
            }
        }

        return DirectorsByPerson::of($own);
    }

    /**
     * Ensure members_early_access_days is never null.
     *
     * @return Attribute<int, int>
     */
    protected function membersEarlyAccessDays(): Attribute
    {
        return Attribute::make(
            set: fn (mixed $value): int => (int) ($value ?? 0),
        );
    }

    /**
     * By start time and, for tables starting together (the same slot of an event), by title
     * and then id: PostgreSQL returns tied rows in no fixed order, and a list that pages
     * would repeat or skip them.
     *
     * @param  Builder<GameTableModel>  $query
     * @param  'asc'|'desc'  $direction
     * @return Builder<GameTableModel>
     */
    public function scopeOrderedByStart(Builder $query, string $direction = 'asc'): Builder
    {
        return $query
            ->orderBy('starts_at', $direction)
            ->orderBy('title')
            ->orderBy('id');
    }

    /**
     * The tables a person directs, or directed if they were played, as a query: the rule of
     * effective_game_masters in SQL, for lists that filter, limit and count in the database. With
     * `$namePublic` set, only those whose pages may name them (true) or may not (false): hidden on one of
     * their records there, their name is hidden. Never to decide who may do something: that is scopeManagedBy().
     *
     * @param  Builder<GameTableModel>  $query
     * @return Builder<GameTableModel>
     */
    public function scopeDirectedBy(Builder $query, string $userId, ?bool $namePublic = null): Builder
    {
        $query->withDirector(static fn (Builder $gm): Builder => $gm->linkedTo($userId, $namePublic));

        return $namePublic === true
            ? $query->whereNot(static fn (Builder $hidden): Builder => $hidden->withDirector(static fn (Builder $gm): Builder => $gm->linkedTo($userId, false)))
            : $query;
    }

    /**
     * The tables a person manages now: the rule of managingGameMasters() in SQL.
     *
     * @param  Builder<GameTableModel>  $query
     * @return Builder<GameTableModel>
     */
    public function scopeManagedBy(Builder $query, string $userId): Builder
    {
        return $this->managedByWhoever($query, static fn (Builder $gm): Builder => $gm->linkedTo($userId));
    }

    /**
     * @param  Builder<GameTableModel>  $query
     * @param  Closure(Builder<GameMasterModel>): Builder<GameMasterModel>  $which
     * @return Builder<GameTableModel>
     */
    private function managedByWhoever(Builder $query, Closure $which): Builder
    {
        return $query->where(fn (Builder $managed) => $managed
            ->whereHas('localGameMasters', $which)
            ->orWhere(fn (Builder $session) => $this->whoseCampaignHas($session, $which)));
    }

    /**
     * The played sessions whose directors are still those of their campaign: the ones a change of its
     * direction would reach (PlayedSessionDirection).
     *
     * @param  Builder<GameTableModel>  $query
     * @return Builder<GameTableModel>
     */
    public function scopeFollowingWhenPlayed(Builder $query): Builder
    {
        return $query
            ->whereNotNull('gametables_tables.campaign_id')
            ->where('gametables_tables.status', TableStatus::Completed->value)
            ->where('gametables_tables.keeps_direction', false);
    }

    /**
     * The tables one of whose effective game masters is as `$which` says.
     *
     * @param  Builder<GameTableModel>  $query
     * @param  Closure(Builder<GameMasterModel>): Builder<GameMasterModel>  $which
     * @return Builder<GameTableModel>
     */
    public function scopeWithDirector(Builder $query, Closure $which): Builder
    {
        return $query->where(fn (Builder $directed) => $directed
            ->whereHas('localGameMasters', $which)
            ->orWhere(fn (Builder $played) => $played
                ->where('gametables_tables.keeps_direction', true)
                ->whereHas('keptGameMasters', $which))
            ->orWhere(fn (Builder $session) => $this->whoseCampaignHas($session, $which)
                ->where('gametables_tables.keeps_direction', false)));
    }

    /**
     * The sessions whose campaign has now a game master, not excluded from them, who is as `$which` says.
     *
     * @param  Builder<GameTableModel>  $session
     * @param  Closure(Builder<GameMasterModel>): Builder<GameMasterModel>  $which
     * @return Builder<GameTableModel>
     */
    private function whoseCampaignHas(Builder $session, Closure $which): Builder
    {
        return $session
            ->whereNotNull('gametables_tables.campaign_id')
            ->whereHas('campaign.gameMasters', fn (Builder $gm) => $which($gm)
                ->whereNotIn('gametables_game_masters.id', fn (QueryBuilder $excluded) => $excluded
                    ->select('gametables_table_gm.game_master_id')
                    ->from('gametables_table_gm')
                    ->whereColumn('gametables_table_gm.game_table_id', 'gametables_tables.id')
                    ->where('gametables_table_gm.excluded', true)));
    }

    /**
     * The tables their own page shows: published ones, to guests too. The one rule for opening a
     * table's page, also what other modules are told they may link to.
     *
     * @param  Builder<GameTableModel>  $query
     * @return Builder<GameTableModel>
     */
    public function scopeShownOnItsPage(Builder $query): Builder
    {
        return $query->where('is_published', true);
    }

    /**
     * Whether this table's own page opens: the same rule as scopeShownOnItsPage(), for one loaded row.
     */
    public function isShownOnItsPage(): bool
    {
        return $this->getAttribute('is_published') === true;
    }

    /**
     * The tables the public listing shows, before its date cut: published and neither draft nor cancelled
     * (tables created from the site stay unpublished until approved). The site search offers the same
     * ones, past tables included, so both read this rule.
     *
     * @param  Builder<GameTableModel>  $query
     * @return Builder<GameTableModel>
     */
    public function scopePubliclyListed(Builder $query): Builder
    {
        return $query
            ->where('is_published', true)
            ->whereNotIn('status', [TableStatus::Cancelled->value, TableStatus::Draft->value]);
    }

    /**
     * Get the entity type for slug redirects.
     */
    public function getSlugEntityType(): string
    {
        return 'game_table';
    }

    /**
     * Get the route key name for route model binding.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Resolve a web route key: the slug first, then the id when the key is a UUID. The edit
     * request and the controller both resolve the table here, so they always read the same row.
     */
    public static function findBySlugOrId(string $key): ?self
    {
        $table = self::query()->where('slug', $key)->first();

        if ($table === null && Str::isUuid($key)) {
            return self::query()->find($key);
        }

        return $table;
    }
}
