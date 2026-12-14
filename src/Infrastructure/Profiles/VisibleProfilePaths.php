<?php

declare(strict_types=1);

namespace Modules\GameTables\Infrastructure\Profiles;

use App\Application\Profiles\Services\VisibleProfilesInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The public profile addresses among some accounts that one viewer may open (game-tables#366), as
 * the core's profile page decides (VisibleProfilesInterface, core#840): what a list of people links
 * their names to. Hidden, deactivated or anonymized profiles, accounts without a profile row and, for
 * anybody but the owner, profiles without a public name give no address. The address always comes
 * from the core, never from a name or an id.
 *
 * A missing link costs nothing but the shortcut, so a failure fails closed to no address at all: the
 * contract already does so, and anything it throws anyway is logged with its class only.
 *
 * The contract is resolved per call, as the core binds it per request or job.
 */
final readonly class VisibleProfilePaths
{
    public function __construct(
        private Container $container,
    ) {}

    /**
     * @param  list<string>  $userIds  account ids
     * @return array<string, string> `/miembros/<handle>` by account id in lower case
     */
    public function among(array $userIds, ?Authenticatable $viewer): array
    {
        if ($userIds === []) {
            return [];
        }

        try {
            $profiles = $this->container->make(VisibleProfilesInterface::class);
            $paths = [];

            // The contract takes at most MAX_IDS accounts a call and refuses more: never cut in silence
            foreach (array_chunk($userIds, VisibleProfilesInterface::MAX_IDS) as $chunk) {
                foreach ($profiles->among($chunk, $viewer) as $profile) {
                    $paths[$profile->userId] = route('profiles.show', ['handle' => $profile->handle], false);
                }
            }

            return $paths;
        } catch (Throwable $exception) {
            Log::warning('Game tables: the public profiles of a list could not be read.', ['exception' => $exception::class]);

            return [];
        }
    }
}
