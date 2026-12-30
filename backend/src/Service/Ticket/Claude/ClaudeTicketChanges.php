<?php

declare(strict_types=1);

namespace App\Service\Ticket\Claude;

use App\Dto\Ticket\RestorationRequest;
use App\Dto\Ticket\RevisionText;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketPassage;
use App\Dto\Ticket\TicketRevisionDetails;
use App\Dto\Ticket\TicketTextChange;
use App\Dto\Ticket\TicketTextsChange;
use App\Entity\Ticket;
use App\Entity\TicketRevision;
use App\Entity\User;
use App\Enum\TicketField;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Markdown\ClaudeTextCleaner;
use App\Service\Ticket\TicketEditor;
use Symfony\Component\HttpFoundation\Response;

/**
 * Changes the texts of a ticket for Claude, which only names the passages that change.
 */
final readonly class ClaudeTicketChanges
{
    public function __construct(
        private OdooConfiguration $configuration,
        private TicketEditor $editor,
        private ClaudeTextCleaner $cleaner,
        private TicketLinks $links,
    ) {
    }

    /**
     * @param list<TicketPassage> $passages
     * @param string|null         $text     instead of passages, for the title or an empty description
     *
     * @return TicketRevision|null null if the text is the same as before
     *
     * @throws ApiProblemException if nothing was written, or it is not known whether it was
     * @throws OdooException
     */
    public function change(User $user, Ticket $ticket, TicketField $field, string $version, array $passages, ?string $text, bool $acceptFormattingLoss): ?TicketRevision
    {
        $this->configuration->requireWriting();

        if (([] === $passages) === (null === $text)) {
            throw $this->createException('change_incomplete', 'Pass either passages or text.');
        }

        $texts = $this->editor->getTexts($user, $ticket->getType(), $ticket->getOdooId());
        $current = $texts->get($field);

        if (!TextVersion::isOf($version, $current->hash)) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'ticket_changed', 'The ticket was changed in Odoo meanwhile.');
        }

        if (null === $current->text) {
            throw $this->createException('text_too_long', 'The text is too long to be changed here.');
        }

        // Exactly what Claude has read.
        $shown = $field->isHtml() ? $this->cleaner->clean($current->text) : $current->text;

        if (null !== $text && $field->isHtml() && '' !== $shown) {
            throw $this->createException('text_not_empty', 'The field already has a text. Name the passages that change.');
        }

        $changed = $text ?? $this->replacePassages($shown, $passages);
        $changed = $field->isHtml()
            ? $this->links->restore($user, $ticket, $changed, $current->text)
            : trim((string) preg_replace('~\s+~u', ' ', $changed));
        $this->checkLength($field, $changed);
        $change = new TicketTextChange($changed, $current->hash);

        return $this->editor->change($user, $ticket->getType(), $ticket->getOdooId(), new TicketTextsChange(
            TicketField::Title === $field ? $change : null,
            TicketField::Description === $field ? $change : null,
            TicketField::InternalDescription === $field ? $change : null,
            $acceptFormattingLoss,
        ));
    }

    /**
     * Only as long as Odoo has the texts the revision has written. The user can compare and decide otherwise in the UI.
     *
     * @return TicketRevision|null null if the texts are the same as before
     *
     * @throws ApiProblemException if nothing was written, or it is not known whether it was
     * @throws OdooException
     */
    public function restore(User $user, Ticket $ticket, int $revisionId): ?TicketRevision
    {
        $this->configuration->requireWriting();
        $revision = array_find(
            $this->editor->getRevisions($user, $ticket->getType(), $ticket->getOdooId()),
            static fn (TicketRevisionDetails $revision): bool => $revision->id === $revisionId,
        ) ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'revision_not_found', 'The previous texts are no longer available.');
        $getHash = static fn (TicketField $field): string => (string) array_find($revision->texts, static fn (RevisionText $text): bool => $text->field === $field)?->writtenHash;

        return $this->editor->restore($user, $ticket->getType(), $ticket->getOdooId(), $revisionId, new RestorationRequest(
            $getHash(TicketField::Title),
            $getHash(TicketField::Description),
            $getHash(TicketField::InternalDescription),
        ));
    }

    /**
     * All passages are searched in the text Claude has read, so their order does not matter.
     *
     * @param list<TicketPassage> $passages
     */
    private function replacePassages(string $text, array $passages): string
    {
        $places = [];

        foreach ($passages as $passage) {
            $count = '' === $passage->old ? 0 : substr_count($text, $passage->old);
            $start = '' === $passage->old ? false : strpos($text, $passage->old);

            if (false === $start) {
                throw $this->createException('passage_not_found', \sprintf('The text does not contain "%s".', $passage->old));
            }

            // Also finds a second place that overlaps with the first one.
            if ($count > 1 || false !== strpos($text, $passage->old, $start + 1)) {
                throw $this->createException('passage_ambiguous', \sprintf('The text contains "%s" more than once.', $passage->old));
            }

            $places[$start] = isset($places[$start]) ? throw $this->createOverlapException() : $passage;
        }

        ksort($places);
        $result = '';
        $end = 0;

        foreach ($places as $start => $passage) {
            if ($start < $end) {
                throw $this->createOverlapException();
            }

            $result .= substr($text, $end, $start - $end).$passage->new;
            $end = $start + \strlen($passage->old);
        }

        return $result.substr($text, $end);
    }

    private function checkLength(TicketField $field, string $text): void
    {
        if (TicketField::Title === $field && '' === $text) {
            throw $this->createException('text_empty', 'The title is empty.');
        }

        if (mb_strlen($text) > ($field->isHtml() ? TicketDraftRequest::MAX_TEXT_LENGTH : TicketDraftRequest::MAX_TITLE_LENGTH)) {
            throw $this->createException('text_too_long', 'The text is too long.');
        }
    }

    private function createOverlapException(): ApiProblemException
    {
        return $this->createException('passages_overlap', 'Two passages overlap. Join them.');
    }

    private function createException(string $code, string $message): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, $code, $message);
    }
}
