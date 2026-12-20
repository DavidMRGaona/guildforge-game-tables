<?php

declare(strict_types=1);

namespace Modules\GameTables\Notifications\Concerns;

use App\Application\Mail\Content\DTOs\ResolvedMailContentDTO;
use App\Application\Mail\Content\Services\EditableMailContentInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Domain\Mail\Content\MailContentDocument;

/**
 * What the association wrote for a mail to people taking part (game-tables#376, core#1005), asked
 * for when the mail is built in the queue worker; or, for the panel's preview, the unsaved content.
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

    private function siteName(): string
    {
        return app(SiteBrandingServiceInterface::class)->siteName();
    }
}
