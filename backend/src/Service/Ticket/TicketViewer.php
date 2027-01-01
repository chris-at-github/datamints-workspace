<?php

declare(strict_types=1);

namespace App\Service\Ticket;

use App\Dto\Odoo\OdooMessage;
use App\Dto\Odoo\OdooRecord;
use App\Dto\Odoo\OdooReference;
use App\Dto\Ticket\RelatedTicket;
use App\Dto\Ticket\TicketAttachment;
use App\Dto\Ticket\TicketConversation;
use App\Dto\Ticket\TicketDescription;
use App\Dto\Ticket\TicketDetails;
use App\Dto\Ticket\TicketMessage;
use App\Entity\TicketEntry;
use App\Entity\TicketFavorite;
use App\Entity\User;
use App\Enum\TicketDescriptionField;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\TicketDraftRepository;
use App\Repository\TicketEntryRepository;
use App\Repository\TicketFavoriteRepository;
use App\Repository\TicketNoteRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooClient;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Note\EditableNotes;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reads a single ticket from Odoo, also one that is not in the user's list. Nothing of it is stored.
 */
final readonly class TicketViewer
{
    public function __construct(
        private OdooAccount $odooAccount,
        private OdooConfiguration $configuration,
        private OdooTicketReader $ticketReader,
        private OdooMessageReader $messageReader,
        private EditableNotes $editableNotes,
        private OdooHtmlCleaner $htmlCleaner,
        private ConversationWriter $conversationWriter,
        private TicketEntryRepository $entryRepository,
        private TicketFavoriteRepository $favoriteRepository,
        private TicketDraftRepository $draftRepository,
        private TicketNoteRepository $noteRepository,
    ) {
    }

    /**
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function getDetails(User $user, TicketType $type, int $odooId): TicketDetails
    {
        $client = $this->odooAccount->createClient($user);
        $ticket = $this->ticketReader->get($client, $type, $odooId);
        $subtasks = TicketType::Project === $type ? $this->ticketReader->findSubtasks($client, $odooId) : [];
        $entry = $this->entryRepository->findOneOfUser($user, $type, $odooId);

        $rawText = $this->draftRepository->findOneByTicket($user, $type, $odooId)?->getRawText();

        return new TicketDetails(
            $type,
            $odooId,
            $ticket->number,
            $ticket->title,
            $ticket->stage,
            $ticket->group->name ?? '',
            $this->configuration->getRecordUrl($type->getModel(), $odooId),
            $ticket->parent instanceof OdooReference ? RelatedTicket::fromParent($ticket->parent) : null,
            array_map(RelatedTicket::fromSubtask(...), $subtasks),
            $entry instanceof TicketEntry,
            $entry instanceof TicketEntry && $entry->isArchived(),
            $entry instanceof TicketEntry && $entry->isReleased(),
            $this->favoriteRepository->findOneOfUser($user, $type, $odooId) instanceof TicketFavorite,
            '' === $rawText ? null : $rawText,
        );
    }

    /**
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function getDescription(User $user, TicketType $type, int $odooId, TicketDescriptionField $field): TicketDescription
    {
        $records = $this->search($this->odooAccount->createClient($user), $type->getModel(), [
            'domain' => [['id', '=', $odooId]],
            'fields' => [$field->getOdooField()],
            'context' => ['active_test' => false],
        ]);
        $record = $records[0]
            ?? throw new ApiProblemException(Response::HTTP_NOT_FOUND, 'ticket_not_found', 'Odoo has no such ticket, or you may not read it.');

        return new TicketDescription($this->htmlCleaner->clean($record->getString($field->getOdooField())));
    }

    /**
     * Comments and emails with the attachments of the ticket, without the messages Odoo writes itself.
     *
     * @throws ApiProblemException if the ticket does not exist or the user may not read it
     * @throws OdooException
     */
    public function getConversation(User $user, TicketType $type, int $odooId): TicketConversation
    {
        $client = $this->odooAccount->createClient($user);
        // An unknown ticket would look like one without messages.
        $this->ticketReader->get($client, $type, $odooId);

        $messages = $this->messageReader->findAll($client, $type, $odooId);
        $attachments = array_map(
            fn (OdooRecord $record): TicketAttachment => new TicketAttachment(
                $record->getId(),
                $record->getString('name'),
                $record->getString('mimetype'),
                $record->getInt('file_size'),
                $this->configuration->getDownloadUrl($record->getId()),
                $this->isInternal($record->getId(), $messages),
            ),
            $this->search($client, 'ir.attachment', [
                'domain' => [['res_model', '=', $type->getModel()], ['res_id', '=', $odooId]],
                'fields' => ['name', 'mimetype', 'file_size'],
                'order' => 'id asc',
            ]),
        );
        $editableIds = $this->editableNotes->findIds($user, $messages);
        $claudeIds = $this->noteRepository->findMessageIdsOfClaude($user, $type, $odooId);
        $shown = array_map(fn (OdooMessage $message): TicketMessage => new TicketMessage(
            $message->id,
            $message->date,
            $message->author,
            $message->internal,
            $this->htmlCleaner->clean($message->html),
            array_values(array_map(
                static fn (TicketAttachment $attachment): string => $attachment->name,
                array_filter($attachments, static fn (TicketAttachment $attachment): bool => \in_array($attachment->id, $message->attachmentIds, true)),
            )),
            \in_array($message->id, $editableIds, true),
            \in_array($message->id, $claudeIds, true),
        ), $messages);

        return new TicketConversation($shown, $attachments, $this->conversationWriter->isTooLong($shown));
    }

    /**
     * @param list<OdooMessage> $messages
     */
    private function isInternal(int $attachmentId, array $messages): bool
    {
        $using = array_filter($messages, static fn (OdooMessage $message): bool => \in_array($attachmentId, $message->attachmentIds, true));

        return [] !== $using && array_all($using, static fn (OdooMessage $message): bool => $message->internal);
    }

    /**
     * @param array<string, mixed> $parameters
     *
     * @return list<OdooRecord>
     */
    private function search(OdooClient $client, string $model, array $parameters): array
    {
        return OdooRecord::fromAnswer($client->call($model, 'search_read', $parameters));
    }
}
