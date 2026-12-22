<?php

declare(strict_types=1);

namespace Modules\GameTables\Http\Controllers;

use App\Application\Seo\DTOs\SeoPageDTO;
use App\Application\Seo\Services\SeoMetadataFactoryInterface;
use App\Domain\Text\ParticipantInformation;
use App\Http\Controllers\Controller;
use App\Http\Rules\ParticipantInformationLength;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Modules\GameTables\Application\Services\ParticipantInformationServiceInterface;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\CampaignModel;
use Modules\GameTables\Infrastructure\Persistence\Eloquent\Models\GameTableModel;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * «Información para los inscritos» from the site (game-tables#376): the author of a single table or
 * its directors, and a campaign's direction, change it at any time, whatever its status (draft, in
 * review, published). Only this field is saved, so nothing goes back to review. Who may do it is
 * decided before the text is read; anybody else gets 403, a record that does not exist 404.
 */
final class ParticipantInformationController extends Controller
{
    public function __construct(
        private readonly ParticipantInformationServiceInterface $information,
        private readonly SeoMetadataFactoryInterface $seo,
    ) {}

    public function editTable(Request $request, string $gameTable): SymfonyResponse
    {
        $table = $this->editableTable($request, $gameTable);

        return $this->page(
            title: $table->title,
            kind: 'table',
            text: $table->participant_information,
            url: route('gametables.participant-information.update', $table->id),
            // A published table's page shows the block; otherwise «Mis mesas»
            backUrl: $table->is_published && $table->slug !== null ? route('gametables.show', $table->slug) : route('gametables.my-tables'),
        );
    }

    public function updateTable(Request $request, string $gameTable): RedirectResponse
    {
        $table = $this->editableTable($request, $gameTable);

        $text = $this->validatedText($request);

        if (! $this->leftUntouched($request)) {
            $this->information->updateTable($table->id, $text);
        }

        return redirect()->route('gametables.participant-information.edit', $table->id)
            ->with('success', __('game-tables::messages.participant_information.saved'));
    }

    public function editCampaign(Request $request, string $id): SymfonyResponse
    {
        $campaign = $this->editableCampaign($request, $id);

        return $this->page(
            title: $campaign->title,
            kind: 'campaign',
            text: $campaign->participant_information,
            url: route('campaigns.participant-information.update', $campaign->id),
            backUrl: $campaign->is_published && $campaign->slug !== null ? route('campaigns.show', $campaign->slug) : route('campaigns.my-campaigns'),
        );
    }

    public function updateCampaign(Request $request, string $id): RedirectResponse
    {
        $campaign = $this->editableCampaign($request, $id);

        $text = $this->validatedText($request);

        if (! $this->leftUntouched($request)) {
            $this->information->updateCampaign($campaign->id, $text);
        }

        return redirect()->route('campaigns.participant-information.edit', $campaign->id)
            ->with('success', __('game-tables::messages.participant_information.saved'));
    }

    private function editableTable(Request $request, string $key): GameTableModel
    {
        $table = GameTableModel::findBySlugOrId($key);

        abort_unless($table instanceof GameTableModel, 404);
        abort_unless($this->information->mayEditTable($table->id, (string) $request->user()?->getAuthIdentifier()), 403);

        return $table;
    }

    private function editableCampaign(Request $request, string $id): CampaignModel
    {
        $campaign = CampaignModel::query()->find($id);

        abort_unless($campaign instanceof CampaignModel, 404);
        abort_unless($this->information->mayEditCampaign($campaign->id, (string) $request->user()?->getAuthIdentifier()), 403);

        return $campaign;
    }

    /**
     * @param  'table'|'campaign'  $kind
     */
    private function page(string $title, string $kind, ?string $text, string $url, string $backUrl): SymfonyResponse
    {
        // The text may carry contact or access details: never kept by a shared or browser cache
        $page = Inertia::render('GameTables/ParticipantInformation', [
            'record' => ['kind' => $kind, 'title' => $title],
            'editor' => ['text' => $text, 'maxLength' => ParticipantInformation::MAX_LENGTH, 'url' => $url],
            'backUrl' => $backUrl,
            'seo' => $this->seo->forPage(new SeoPageDTO(
                title: (string) __('game-tables::messages.participant_information.page_title', ['title' => $title]),
                noindex: true,
            ))->toArray(),
        ]);

        $response = $page->toResponse(request());
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }

    /**
     * The text the page was opened with, sent back as it was: it may have been changed or emptied since,
     * with somebody's data among other things, and writing it would bring it back.
     */
    private function leftUntouched(Request $request): bool
    {
        return $request->has('loaded') && $request->input('loaded') === $request->input('participant_information');
    }

    /**
     * As written, or null when it holds nothing to show (blanks and invisible characters only).
     */
    private function validatedText(Request $request): ?string
    {
        // Required to be sent, even empty: a request without it never wipes the text
        $text = $request->validate(['participant_information' => ['present', ...ParticipantInformationLength::rules()]])['participant_information'] ?? null;

        return is_string($text) && ! ParticipantInformation::isEmpty($text) ? $text : null;
    }
}
