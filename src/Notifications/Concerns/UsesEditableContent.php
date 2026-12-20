<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\Concerns;

use App\Application\Mail\Content\DTOs\ResolvedMailContentDTO;
use App\Application\Mail\Content\Services\EditableMailContentInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Support\Facades\Log;
use Modules\GameTables\Application\Services\ParticipantInformationServiceInterface;
use Throwable;

/**
 * What the association wrote for a mail to people taking part (game-tables#376, core#1005), asked
 * for when the mail is built in the queue worker; or, for the panel's preview, the unsaved content.
 * Also the table's «Información para los inscritos», read then too.
 */
trait UsesEditableContent
{
    /** The panel's preview: this unsaved content (null: the original text) instead of the stored one */
    private bool $previewing = false;

    private ?MailContentDocument $previewDocument = null;

    /**
     * The same notification for the panel's preview.
     */
    public function previewing(?MailContentDocument $document): static
    {
        $preview = clone $this;
        $preview->previewing = true;
        $preview->previewDocument = $document;

        return $preview;
    }

    /**
     * @param  array<string, string|null>  $values  plain text: the core escapes them
     */
    private function editableContent(string $key, array $values): ResolvedMailContentDTO
    {
        $editable = app(EditableMailContentInterface::class);

        if (! $this->previewing) {
            return $editable->for($key, $values);
        }

        return $this->previewDocument instanceof MailContentDocument
            ? $editable->resolve($key, $this->previewDocument, $values)
            : ResolvedMailContentDTO::original();
    }

    /**
     * The table's «Información para los inscritos» (its campaign's for a session), read when the mail
     * is built, so a reminder sent days later carries the text in force; the sample one in the
     * preview. A failure to read it never stops the mail: it goes out without the block.
     */
    private function participantInformation(?string $gameTableId): ?string
    {
        if ($this->previewing) {
            return __('game-tables::emails.editable.sample.participant_information');
        }

        if ($gameTableId === null) {
            return null;
        }

        try {
            return app(ParticipantInformationServiceInterface::class)->forTable($gameTableId);
        } catch (Throwable $e) {
            Log::warning('Participant information could not be read for a mail', [
                'game_table_id' => $gameTableId,
                'exception' => $e::class,
            ]);

            return null;
        }
    }

    private function siteName(): string
    {
        return app(SiteBrandingServiceInterface::class)->siteName();
    }
}
