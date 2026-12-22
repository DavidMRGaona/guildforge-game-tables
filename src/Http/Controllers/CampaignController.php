<?php

declare(strict_types=1);

namespace Modules\GameTables\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use App\Application\Services\SlugRedirectServiceInterface;
use App\Http\Concerns\BuildsPaginatedResponse;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\GameTables\Application\DTOs\CampaignResponseDTO;
use Modules\GameTables\Application\Services\AssociationRoleNameInterface;
use Modules\GameTables\Application\Services\CampaignQueryServiceInterface;
use Modules\GameTables\Application\Services\CampaignRosterQueryInterface;
use Modules\GameTables\Domain\Enums\TableFormat;
use Modules\GameTables\Http\Concerns\ReadsListFilters;
use Modules\GameTables\Http\Resources\CampaignResource;
use Modules\GameTables\Http\Support\GenreFilter;
use Modules\GameTables\Http\Support\ParticipantInformationProps;
use Modules\GameTables\Http\Support\SubjectSurveyLinks;
use Modules\GameTables\Infrastructure\Surveys\CampaignSurveySubjectSource;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class CampaignController extends Controller
{
    use BuildsPaginatedResponse;
    use ReadsListFilters;

    private const int PER_PAGE = 12;

    /**
     * The join box states of the people who may see the link of the online session.
     *
     * @var list<string>
     */
    private const array ONLINE_URL_STATES = ['director', 'member'];

    public function __construct(
        private readonly CampaignQueryServiceInterface $queryService,
        private readonly SlugRedirectServiceInterface $slugRedirectService,
        private readonly SeoMetadataFactoryInterface $seo,
        private readonly CampaignRosterQueryInterface $rosterQuery,
        private readonly SubjectSurveyLinks $surveyLinks,
    ) {}

    public function index(Request $request): Response
    {
        $page = $this->getCurrentPage();

        $gameSystemIds = $this->readUuidListFilter($request, 'systems');

        $status = $request->query('status');
        $status = is_string($status) && $status !== '' ? $status : null;

        $genre = GenreFilter::chosen($request);

        $campaigns = $this->queryService->getPublishedCampaignsPaginated(
            page: $page,
            perPage: self::PER_PAGE,
            gameSystemIds: $gameSystemIds,
            status: $status,
            genre: $genre,
        );

        $total = $this->queryService->getPublishedCampaignsTotal(
            gameSystemIds: $gameSystemIds,
            status: $status,
            genre: $genre,
        );

        $gameSystems = $this->queryService->getGameSystemsWithCampaigns();

        return Inertia::render('Campaigns/Index', [
            'campaigns' => $this->buildPaginatedResponse(
                items: $campaigns,
                total: $total,
                page: $page,
                perPage: self::PER_PAGE,
                resourceClass: CampaignResource::class,
            ),
            'gameSystems' => $gameSystems,
            'genres' => GenreFilter::options($this->queryService->getGenreKeysInList(), $genre),
            'currentFilters' => [
                'systems' => $gameSystemIds ?? [],
                'status' => $status,
                'genre' => $genre,
            ],
            'seo' => $this->seo->forPage(new SeoPageDTO(
                title: (string) __('game-tables::messages.seo.campaigns_title'),
                description: (string) __('game-tables::messages.seo.campaigns_description'),
            ))->toArray(),
        ]);
    }

    public function show(string $identifier): SymfonyResponse
    {
        // 1. Try to find by slug directly
        $campaign = $this->queryService->findPublishedBySlug($identifier);

        if ($campaign instanceof CampaignResponseDTO) {
            // What the viewer can do with the roster: ask to join, withdraw, leave or manage it
            $joinBox = $this->rosterQuery->joinBox($campaign->id, auth()->id() !== null ? (string) auth()->id() : null);

            $participantInformation = app(ParticipantInformationProps::class)->forCampaign(
                $campaign->id,
                auth()->id() !== null ? (string) auth()->id() : null,
                online: $campaign->tableFormat === TableFormat::Online,
            );

            $page = Inertia::render('Campaigns/Show', [
                // The link of the online session only reaches the directors and the roster
                'campaign' => CampaignResource::forViewer($campaign, in_array($joinBox->state, self::ONLINE_URL_STATES, true))->resolve(),
                'joinBox' => $joinBox->toArray(),
                // The site's association member role, named by a members-only join box
                'associationRole' => app(AssociationRoleNameInterface::class)->displayName(),
                // Its surveys, through the core: a surveys module answers, and without one nothing shows
                'surveyLinks' => auth()->id() !== null
                    ? $this->surveyLinks->for(CampaignSurveySubjectSource::TYPE, $campaign->id, (string) auth()->id())
                    : null,
                // «Información para los inscritos»: the lines only for its roster and direction (game-tables#376)
                ...$participantInformation,
                'seo' => $this->seo->forPage(new SeoPageDTO(
                    title: $campaign->title,
                    description: $campaign->description,
                    imagePublicId: $campaign->imagePublicId,
                ))->toArray(),
            ]);

            return ParticipantInformationProps::keptPrivate($page->toResponse(request()), $participantInformation);
        }

        // 2. Check if this is an old slug that redirects to a new one
        $currentSlug = $this->slugRedirectService->resolveCurrentSlug($identifier, 'campaign');
        if ($currentSlug !== null) {
            return redirect()->route('campaigns.show', $currentSlug, 301);
        }

        // 3. If it looks like a UUID, try finding by ID and redirect to slug
        if (Str::isUuid($identifier)) {
            $campaign = $this->queryService->findPublished($identifier);
            if ($campaign instanceof CampaignResponseDTO && $campaign->slug !== null) {
                return redirect()->route('campaigns.show', $campaign->slug, 301);
            }
        }

        // 4. Not found
        abort(404);
    }
}
