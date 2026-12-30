<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooTicketTexts;
use App\Dto\Ticket\RestorationRequest;
use App\Dto\Ticket\RevisionText;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketRevisionDetails;
use App\Dto\Ticket\TicketText;
use App\Dto\Ticket\TicketTextChange;
use App\Dto\Ticket\TicketTexts;
use App\Dto\Ticket\TicketTextsChange;
use App\Entity\TicketEntry;
use App\Entity\TicketRevision;
use App\Entity\User;
use App\Enum\TicketField;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Repository\TicketEntryRepository;
use App\Repository\TicketRevisionRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooClient;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Markdown\FormattingLossDetector;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Changes the texts of tickets that exist in Odoo.
 *
 * Every change names the version it is based on. Odoo cannot check it while writing, so a change made by somebody else
 * in the moment between reading and writing stays unnoticed.
 */
final readonly class TicketEditor
{
    public function __construct(
        private OdooConfiguration $configuration,
        private OdooAccount $odooAccount,
        private OdooTicketReader $ticketReader,
        private OdooTicketWriter $ticketWriter,
        private OdooMarkdownReader $markdownReader,
        private OdooHtmlWriter $htmlWriter,
        private FormattingLossDetector $lossDetector,
        private TicketEntryRepository $entryRepository,
        private TicketRevisionRepository $revisionRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @throws ApiProblemException if the ticket cannot be read
     * @throws OdooException
     */
    public function getTexts(User $user, TicketType $type, int $odooId): TicketTexts
    {
        $texts = $this->ticketReader->getTexts($this->odooAccount->createClient($user), $type, $odooId);

        return new TicketTexts(...array_map(fn (TicketField $field): TicketText => new TicketText(
            $this->toShownText($field, $texts->get($field)),
            $texts->getHash($field),
            $field->isHtml() ? $this->lossDetector->detect($texts->get($field)) : [],
        ), TicketField::cases()));
    }

    /**
     * Writes the fields whose text is another one than in Odoo.
     *
     * @return TicketRevision|null null if there was nothing to write
     *
     * @throws ApiProblemException if nothing was written, or it is not known whether it was
     * @throws OdooException
     */
    public function change(User $user, TicketType $type, int $odooId, TicketTextsChange $change): ?TicketRevision
    {
        $this->configuration->requireWriting();
        $entry = $this->getEditableEntry($user, $type, $odooId);
        $client = $this->odooAccount->createClient($user);
        $current = $this->ticketReader->getTexts($client, $type, $odooId);
        $values = [];

        foreach (TicketField::cases() as $field) {
            $fieldChange = $change->get($field);

            if (!$fieldChange instanceof TicketTextChange) {
                continue;
            }

            $this->checkVersion($current, $field, $fieldChange->hash);
            $text = trim($fieldChange->text);

            if ($text !== $this->toText($field, $current->get($field))) {
                $values[$field->value] = $field->isHtml() ? $this->htmlWriter->fromMarkdown($text) : $text;
            }
        }

        if (!$change->acceptFormattingLoss) {
            $this->checkFormatting($current, $values);
        }

        return $this->write($client, $entry, $current, $values);
    }

    /**
     * @return list<TicketRevisionDetails> own changes of the last day, the latest first
     */
    public function getRevisions(User $user, TicketType $type, int $odooId): array
    {
        $this->revisionRepository->deleteExpired($this->clock->now());

        return array_map(fn (TicketRevision $revision): TicketRevisionDetails => new TicketRevisionDetails(
            (int) $revision->getId(),
            $revision->getCreatedAt(),
            array_map(fn (TicketField $field): RevisionText => new RevisionText(
                $field,
                $this->toShownText($field, $revision->getPreviousValue($field)),
                $revision->getWrittenHash($field),
            ), $revision->getFields()),
        ), $this->revisionRepository->findOfTicket($user, $type, $odooId));
    }

    /**
     * Writes the texts from before a change back exactly as they were. This is a change itself, which can be taken back.
     *
     * @return TicketRevision|null null if there was nothing to write
     *
     * @throws ApiProblemException if nothing was written, or it is not known whether it was
     * @throws OdooException
     */
    public function restore(User $user, TicketType $type, int $odooId, int $revisionId, RestorationRequest $request): ?TicketRevision
    {
        $this->configuration->requireWriting();
        $entry = $this->getEditableEntry($user, $type, $odooId);
        $this->revisionRepository->deleteExpired($this->clock->now());
        $revision = array_find(
            $this->revisionRepository->findOfTicket($user, $type, $odooId),
            static fn (TicketRevision $revision): bool => $revision->getId() === $revisionId,
        ) ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'revision_not_found', 'The previous texts are no longer available.');

        $client = $this->odooAccount->createClient($user);
        $current = $this->ticketReader->getTexts($client, $type, $odooId);
        $values = [];

        foreach ($revision->getFields() as $field) {
            $this->checkVersion($current, $field, $request->getHash($field));

            if ($revision->getPreviousValue($field) !== $current->get($field)) {
                $values[$field->value] = $revision->getPreviousValue($field);
            }
        }

        return $this->write($client, $entry, $current, $values);
    }

    /**
     * @throws ApiProblemException if the ticket is not in the list, or archived
     */
    public function getEditableEntry(User $user, TicketType $type, int $odooId): TicketEntry
    {
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId)
            ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'ticket_not_in_list', 'The ticket is not in your list.');

        return $entry->isArchived()
            ? throw new ApiProblemException(Response::HTTP_CONFLICT, 'ticket_archived', 'The ticket is in the archive.') : $entry;
    }

    /**
     * For changes that are not made here, e.g. a note.
     */
    public function recordActivity(User $user, TicketType $type, int $odooId): void
    {
        $this->entryRepository->findOneOfUser($user, $type, $odooId)?->recordActivity($this->clock->now());
        $this->entityManager->flush();
    }

    private function checkVersion(OdooTicketTexts $current, TicketField $field, string $hash): void
    {
        if ($current->getHash($field) !== $hash) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'ticket_changed', 'The ticket was changed in Odoo meanwhile.');
        }
    }

    /**
     * @param array<string, string> $values
     */
    private function checkFormatting(OdooTicketTexts $current, array $values): void
    {
        foreach (TicketField::cases() as $field) {
            if (isset($values[$field->value]) && $field->isHtml() && [] !== $this->lossDetector->detect($current->get($field))) {
                throw new ApiProblemException(Response::HTTP_CONFLICT, 'formatting_loss', 'The change would lose formatting.');
            }
        }
    }

    /**
     * Keeps the current values before they are replaced, so they are not lost even if the answer of Odoo is.
     *
     * @param array<string, string> $values as Odoo stores them, by the values of TicketField
     */
    private function write(OdooClient $client, TicketEntry $entry, OdooTicketTexts $current, array $values): ?TicketRevision
    {
        $fields = array_values(array_filter(TicketField::cases(), static fn (TicketField $field): bool => isset($values[$field->value])));

        if ([] === $fields) {
            return null;
        }

        $ticket = $entry->getTicket();
        $now = $this->clock->now();
        $previousValues = [];

        foreach ($fields as $field) {
            $previousValues[$field->value] = $current->get($field);
        }

        $this->revisionRepository->deleteExpired($now);
        $revision = new TicketRevision($entry->getUser(), $ticket, $previousValues, $now);
        $this->entityManager->persist($revision);
        $this->entityManager->flush();

        try {
            $this->ticketWriter->writeTexts($client, $ticket->getType(), $ticket->getOdooId(), $values);
        } catch (OdooRejectedException|OdooUnauthorizedException $exception) {
            // Certainly not written.
            $this->entityManager->remove($revision);
            $this->entityManager->flush();

            throw $exception instanceof OdooRejectedException ? new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'change_rejected', $exception->reason, $exception) : $exception;
        } catch (OdooException $exception) {
            $written = $this->readWritten($client, $entry);

            if (!$written instanceof OdooTicketTexts || !array_any($fields, static fn (TicketField $field): bool => $written->getHash($field) !== $current->getHash($field))) {
                throw new ApiProblemException(Response::HTTP_BAD_GATEWAY, 'change_unclear', 'Odoo did not confirm the change.', $exception);
            }
        }

        // Odoo cleans HTML when it stores it.
        $written ??= $this->readWritten($client, $entry);

        if ($written instanceof OdooTicketTexts) {
            $hashes = [];

            foreach ($fields as $field) {
                $hashes[$field->value] = $written->getHash($field);
            }

            $revision->confirm($hashes);
        }

        $ticket->rename($values[TicketField::Title->value] ?? $ticket->getTitle());
        $entry->recordActivity($now);
        $this->entityManager->flush();

        return $revision;
    }

    /**
     * The change itself does not depend on it, so an error only leaves the new version unknown.
     */
    private function readWritten(OdooClient $client, TicketEntry $entry): ?OdooTicketTexts
    {
        try {
            return $this->ticketReader->getTexts($client, $entry->getTicket()->getType(), $entry->getTicket()->getOdooId());
        } catch (OdooException|ApiProblemException $exception) {
            $this->logger->warning('A changed ticket could not be read again.', ['exception' => $exception]);

            return null;
        }
    }

    private function toText(TicketField $field, string $value): string
    {
        return $field->isHtml() ? $this->markdownReader->toMarkdown($value) : $value;
    }

    /**
     * @return string|null null if the text is too long to be sent back
     */
    private function toShownText(TicketField $field, string $value): ?string
    {
        $text = $this->toText($field, $value);

        return mb_strlen($text) > ($field->isHtml() ? TicketDraftRequest::MAX_TEXT_LENGTH : TicketDraftRequest::MAX_TITLE_LENGTH) ? null : $text;
    }
}
