<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\Concerns;

use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\GameTables\Domain\Enums\GameMasterRole;
use Modules\GameTables\Infrastructure\Services\AccountPublicName;

/**
 * Trait for shared game master model logic.
 *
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
 * @property-read UserModel|null $user
 * @property-read string $display_name
 */
trait HasGameMasterAttributes
{
    /**
     * Initialize the trait for an instance.
     */
    public function initializeHasGameMasterAttributes(): void
    {
        $this->mergeFillable([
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
        ]);

        $this->mergeCasts([
            'role' => GameMasterRole::class,
            'notify_by_email' => 'boolean',
            'is_name_public' => 'boolean',
        ]);
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'user_id');
    }

    /**
     * The name of this game master: a linked account goes by its public name alone, '' without one or once
     * the account is gone. Its record may keep a copy of the account name in first_name and last_name,
     * which only name somebody without an account.
     */
    public function getDisplayNameAttribute(): string
    {
        if ($this->user_id !== null) {
            return $this->user !== null ? AccountPublicName::of($this->user) ?? '' : '';
        }

        return trim(($this->first_name ?? '').' '.($this->last_name ?? ''));
    }

    /**
     * The name visitors may see: null when the director chose not to show it or has none.
     */
    public function publicName(): ?string
    {
        if (! $this->is_name_public) {
            return null;
        }

        return PublicName::isMissing($this->display_name) ? null : trim($this->display_name);
    }

    /**
     * The title shown with this director: their own, or the game system's for the main game master
     * («Narrador», «Keeper»…). A co-GM keeps the label of their role, which tells them apart.
     */
    public function shownTitle(?string $defaultTitle = null): ?string
    {
        foreach ([$this->custom_title, $this->role === GameMasterRole::Main ? $defaultTitle : null] as $title) {
            if ($title !== null && trim($title) !== '') {
                return $title;
            }
        }

        return null;
    }

    /**
     * How a card names this director: the public name, else the title, else the role's label.
     */
    public function cardName(?string $defaultTitle = null): string
    {
        return $this->publicName() ?? $this->shownTitle($defaultTitle) ?? $this->role->label();
    }
}
