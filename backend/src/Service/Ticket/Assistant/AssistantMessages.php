<?php

declare(strict_types=1);

namespace App\Service\Ticket\Assistant;

use App\Dto\Ticket\CustomerMessageChange;
use App\Dto\Ticket\CustomerMessageDetails;
use App\Dto\Ticket\CustomerMessageRequest;
use App\Dto\Ticket\MessagePreparation;
use App\Dto\Ticket\MessageRecipient;
use App\Dto\Ticket\TicketAttachment;
use App\Dto\Ticket\TicketDraftRequest;
use App\Entity\CustomerMessage;
use App\Entity\Ticket;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\KnownStage;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Odoo\OdooAccount;
use App\Service\Ticket\Claude\TicketLinks;
use App\Service\Ticket\Message\CustomerMessages;
use App\Service\Ticket\Message\OdooRecipientReader;
use App\Service\Ticket\Stage\OdooStageReader;
use App\Service\Ticket\Stage\StageChoice;
use App\Service\Ticket\TicketViewer;
use Symfony\Component\HttpFoundation\Response;

/**
 * The messages to customers the assistant prepares. It can neither send nor discard them. The caller checks the release.
 */
final readonly class AssistantMessages
{
    private const string UNNAMED = 'unnamed';

    public function __construct(
        private CustomerMessages $messages,
        private TicketLinks $links,
        private TicketViewer $viewer,
        private OdooAccount $odooAccount,
        private OdooRecipientReader $recipientReader,
        private OdooStageReader $stageReader,
        private StageChoice $stageChoice,
    ) {
    }

    /**
     * The open draft, if there is one, and what a message needs.
     *
     * @throws ApiProblemException if the user may not read the ticket anymore
     * @throws OdooException
     */
    public function prepare(User $user, Ticket $ticket): MessagePreparation
    {
        $client = $this->odooAccount->createClient($user);
        $stage = $this->stageReader->read($client, $ticket->getType(), $ticket->getOdooId());

        return new MessagePreparation(
            $this->messages->findOfTicket($user, $ticket->getType(), $ticket->getOdooId()),
            $user->getName(),
            array_map($this->getName(...), $this->recipientReader->read($client, $ticket->getType(), $ticket->getOdooId())),
            $stage->current->name ?? '',
            $this->stageChoice->findProposableByAssistant($stage),
        );
    }

    /**
     * @throws ApiProblemException if the ticket has no message that is not sent
     */
    public function getOpen(User $user, Ticket $ticket): CustomerMessage
    {
        $message = $this->messages->findOfTicket($user, $ticket->getType(), $ticket->getOdooId());

        return $message instanceof CustomerMessageDetails
            ? $this->messages->get($user, $message->id)
            : throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'message_not_found', 'The ticket has no message draft. The user may have sent or discarded it.');
    }

    /**
     * @param list<int> $attachmentIds
     *
     * @throws ApiProblemException if the ticket has another draft, or the message is not possible
     * @throws OdooException
     */
    public function create(TicketEntry $entry, string $text, array $attachmentIds, bool $acceptsInternal, ?KnownStage $stage): CustomerMessageDetails
    {
        $user = $entry->getUser();
        $ticket = $entry->getTicket();
        $text = trim($text);
        $attachmentIds = $this->sort($attachmentIds);
        $this->checkText($text);
        $hash = hash('sha256', serialize([$text, $attachmentIds, $stage?->value]));
        $repeated = $this->messages->findRepeated($user, $ticket, $hash);

        if ($repeated instanceof CustomerMessage) {
            return $this->messages->toDetails($repeated);
        }

        $this->checkAttachments($user, $ticket, $attachmentIds, $acceptsInternal);
        $this->checkStage($user, $ticket, $stage);

        return $this->messages->create(
            $user,
            $ticket->getType(),
            $ticket->getOdooId(),
            new CustomerMessageRequest($this->links->restoreForCustomer($user, $ticket, $text), $stage),
            $attachmentIds,
            $hash,
        );
    }

    /**
     * @param string|null     $text          null to keep it
     * @param list<int>|null  $attachmentIds null to keep them
     * @param KnownStage|null $stage         only if $changesStage
     *
     * @throws ApiProblemException if the draft was changed since it was read, or the message is not possible
     * @throws OdooException
     */
    public function change(User $user, Ticket $ticket, int $version, ?string $text, ?array $attachmentIds, bool $acceptsInternal, bool $changesStage, ?KnownStage $stage): CustomerMessageDetails
    {
        if (null === $text && null === $attachmentIds && !$changesStage) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'change_incomplete', 'Pass a text, attachments or a stage.');
        }

        $message = $this->getOpen($user, $ticket);
        $newText = $message->getText();
        $newIds = $message->getLinkedAttachmentIds();
        $newStage = $changesStage ? $stage : $message->getProposedStage();

        if (null !== $text) {
            $this->checkText($text);
            $newText = $this->links->restoreForCustomer($user, $ticket, trim($text), $message->getText());
        }

        if (null !== $attachmentIds && $this->sort($attachmentIds) !== $this->sort($newIds)) {
            // What is already chosen may be a choice of the user.
            $this->checkAttachments($user, $ticket, array_values(array_diff($attachmentIds, $newIds)), $acceptsInternal);
            $newIds = $this->sort($attachmentIds);
        }

        // Already there, e.g. because the answer got lost.
        if ($newText === $message->getText() && $newIds === $message->getLinkedAttachmentIds() && $newStage === $message->getProposedStage()) {
            return $this->messages->toDetails($message);
        }

        if ($newStage !== $message->getProposedStage()) {
            $this->checkStage($user, $ticket, $newStage);
        }

        return $this->messages->change($user, (int) $message->getId(), new CustomerMessageChange($version, $newText, $newIds, $newStage), byAssistant: true);
    }

    /**
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function sort(array $ids): array
    {
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    private function checkText(string $text): void
    {
        if ('' === trim($text)) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'text_empty', 'The message is empty.');
        }

        if (mb_strlen($text) > TicketDraftRequest::MAX_TEXT_LENGTH) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'text_too_long', 'The message is too long.');
        }
    }

    /**
     * @param list<int> $ids
     */
    private function checkAttachments(User $user, Ticket $ticket, array $ids, bool $acceptsInternal): void
    {
        if ([] === $ids) {
            return;
        }

        $attachments = $this->viewer->getConversation($user, $ticket->getType(), $ticket->getOdooId())->attachments;

        foreach ($ids as $id) {
            $attachment = array_find($attachments, static fn (TicketAttachment $attachment): bool => $attachment->id === $id)
                ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'attachment_not_found', \sprintf('The ticket has no attachment %d.', $id));

            if ($attachment->internal && !$acceptsInternal) {
                throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'attachment_internal', \sprintf('Attachment %d (%s) is from an internal note, the customer does not have it.', $id, $attachment->name));
            }
        }
    }

    private function checkStage(User $user, Ticket $ticket, ?KnownStage $stage): void
    {
        if (!$stage instanceof KnownStage) {
            return;
        }

        $possible = $this->stageChoice->findProposableByAssistant($this->stageReader->read($this->odooAccount->createClient($user), $ticket->getType(), $ticket->getOdooId()));

        if (!\in_array($stage, $possible, true)) {
            $names = implode(', ', array_map(static fn (KnownStage $stage): string => $stage->value, $possible));

            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'stage_unavailable', \sprintf('The ticket cannot go to the stage "%s". Possible: %s.', $stage->value, '' === $names ? 'none' : $names));
        }
    }

    /**
     * Odoo uses the address as the name of a contact it only knows from an email.
     */
    private function getName(MessageRecipient $recipient): string
    {
        return '' === $recipient->name || str_contains($recipient->name, '@') ? self::UNNAMED : $recipient->name;
    }
}
