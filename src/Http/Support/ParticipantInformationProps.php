<?php

declare(strict_types=1);

namespace Modules\GameTables\Http\Support;

use App\Domain\Text\ParticipantInformation;
use Modules\GameTables\Application\Services\ParticipantInformationServiceInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Información para los inscritos» on the pages of a table or campaign (game-tables#376): the lines
 * only for whoever may read them, an empty list for everybody else, never the text; and the link
 * to change it only for whoever may do so from the site. Played online, whoever may read them is
 * told when there is nothing: they have no other place to learn how to join.
 */
final readonly class ParticipantInformationProps
{
    public function __construct(
        private ParticipantInformationServiceInterface $information,
    ) {}

    /**
     * @return array{participantInformation: list<list<array{text: string, href: string|null}>>, participantInformationMissing: bool, participantInformationEditUrl: string|null}
     */
    public function forTable(string $gameTableId, ?string $userId, bool $online): array
    {
        $editor = $userId !== null && $this->information->mayEditTable($gameTableId, $userId);

        $sees = $editor || $this->information->seesForTable($gameTableId, $userId);
        $lines = $sees ? ParticipantInformation::lines($this->information->forTable($gameTableId)) : [];

        return [
            'participantInformation' => $lines,
            'participantInformationMissing' => $sees && $online && $lines === [],
            'participantInformationEditUrl' => $editor ? route('gametables.participant-information.edit', $gameTableId) : null,
        ];
    }

    /**
     * @return array{participantInformation: list<list<array{text: string, href: string|null}>>, participantInformationMissing: bool, participantInformationEditUrl: string|null}
     */
    public function forCampaign(string $campaignId, ?string $userId, bool $online): array
    {
        $editor = $userId !== null && $this->information->mayEditCampaign($campaignId, $userId);

        $sees = $editor || $this->information->seesForCampaign($campaignId, $userId);
        $lines = $sees ? ParticipantInformation::lines($this->information->forCampaign($campaignId)) : [];

        return [
            'participantInformation' => $lines,
            'participantInformationMissing' => $sees && $online && $lines === [],
            'participantInformationEditUrl' => $editor ? route('campaigns.participant-information.edit', $campaignId) : null,
        ];
    }

    /**
     * A page carrying the lines is never kept by a shared or browser cache: they may hold contact
     * or access details meant only for this viewer.
     *
     * @param  array{participantInformation: list<list<array{text: string, href: string|null}>>, participantInformationMissing: bool, participantInformationEditUrl: string|null}  $props
     */
    public static function keptPrivate(Response $response, array $props): Response
    {
        if ($props['participantInformation'] !== []) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
