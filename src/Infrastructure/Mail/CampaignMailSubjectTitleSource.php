<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Mail;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Mail\Contracts\MailSubjectTitleSourceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;

/**
 * What the campaigns somebody muted are called now (core#1229). Everybody reads the published ones, as on
 * their page; one that is not, only whoever created it or directs it, and the staff who see the list
 * in the panel or review what is sent from the site.
 */
final readonly class CampaignMailSubjectTitleSource implements MailSubjectTitleSourceInterface
{
    private const array STAFF = ['gametables:campaigns.view_any', 'gametables:campaigns.update'];

    public function __construct(
        private AuthorizationServiceInterface $authorization,
    ) {}

    public function type(): string
    {
        return GameTablesMailSubjects::CAMPAIGN;
    }

    public function titles(array $ids, Authenticatable $account): array
    {
        $ids = array_values(array_filter($ids, Str::isUuid(...)));

        if ($ids === [] || ! $account instanceof UserModel) {
            return [];
        }

        $query = CampaignModel::query()->whereKey($ids);

        if (! $this->authorization->can($account, 'admin.access') || ! $this->authorization->canAny($account, self::STAFF)) {
            $userId = $account->id;
            $query->where(static fn (Builder $read): Builder => $read
                ->shownOnItsPage()
                ->orWhere('created_by', $userId)
                ->orWhereHas('gameMasters', static fn (Builder $director): Builder => $director->linkedTo($userId)));
        }

        $titles = [];

        foreach ($query->get(['id', 'title']) as $found) {
            $titles[$found->id] = $found->title;
        }

        return $titles;
    }
}
