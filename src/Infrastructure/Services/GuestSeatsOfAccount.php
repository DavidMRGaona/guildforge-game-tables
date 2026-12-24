<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Services;

use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Modules\GameTables\Application\Services\RegistrationServiceInterface;
use Modules\GameTables\Domain\Enums\ParticipantStatus;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\ParticipantModel;

/**
 * The seats somebody with an account took without signing in (game-tables#418). The verified address is
 * not enough, since a family may share one: the seat must carry the account's own name, or its public
 * one, and the account must not have a registration of its own at that table. Any other stays, and so
 * does one made after the account was deactivated: whoever left wanted that one.
 */
final readonly class GuestSeatsOfAccount
{
    public function __construct(
        private RegistrationServiceInterface $registrations,
        private TimezoneServiceInterface $timezone,
    ) {}

    /**
     * The active ones at tables still to come. None once the account is anonymized: neither its name nor
     * its address is there to tell.
     *
     * @return list<string>
     */
    public function of(string $userId, #[\SensitiveParameter] ?string $verifiedAddress): array
    {
        $account = $verifiedAddress === null
            ? null
            : UserModel::query()->withTrashed()->whereNull('anonymized_at')->find($userId, ['id', 'name', 'display_name', 'deleted_at']);

        if (! $account instanceof UserModel) {
            return [];
        }

        $names = array_filter([$this->plain($account->name), $this->plain($account->display_name)]);

        return array_values(ParticipantModel::query()
            ->whereNull('user_id')
            ->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower(trim((string) $verifiedAddress))])
            ->whereIn('status', [ParticipantStatus::Pending->value, ParticipantStatus::Confirmed->value, ParticipantStatus::WaitingList->value])
            ->whereIn('game_table_id', GameTableModel::query()->select('id')->where('starts_at', '>', $this->timezone->toStorage(CarbonImmutable::now())))
            ->whereNotIn('game_table_id', ParticipantModel::query()->select('game_table_id')->where('user_id', $userId))
            ->orderBy('game_table_id')
            ->orderBy('id')
            ->get(['id', 'first_name', 'last_name', 'created_at', 'confirmation_sent_at', 'email_confirmed_at'])
            ->filter(fn (ParticipantModel $guest): bool => $account->deleted_at === null || $this->isFromBefore($account->deleted_at, $guest))
            ->filter(fn (ParticipantModel $guest): bool => in_array($this->plain($guest->first_name.' '.$guest->last_name), $names, true))
            ->map(static fn (ParticipantModel $guest): string => $guest->id)
            ->all());
    }

    /**
     * Within the erasure of the account, while its name and address are still there: whoever gets a seat
     * and whoever directs hear of it after the commit, so a preview tells nobody.
     */
    public function releaseBeforeErasing(string $userId, #[\SensitiveParameter] string $verifiedAddress): void
    {
        foreach ($this->of($userId, $verifiedAddress) as $participantId) {
            $this->registrations->releaseSeat($participantId, tellAfterCommit: true);
        }
    }

    /**
     * A row taken up again keeps the day it was first made, so its email's dates count too: signing up
     * writes one of them anew. The same second is no proof.
     */
    private function isFromBefore(CarbonInterface $left, ParticipantModel $guest): bool
    {
        $signs = array_filter([$guest->created_at, $guest->confirmation_sent_at, $guest->email_confirmed_at]);

        return $guest->created_at !== null
            && array_all($signs, static fn (CarbonInterface $sign): bool => $sign->lessThan($left));
    }

    /**
     * Without capitals, accents or stray spaces, which people write differently each time.
     */
    private function plain(?string $name): string
    {
        return Str::lower(Str::ascii(Str::squish($name ?? '')));
    }
}
