<?php

declare(strict_types=1);

namespace App\Service\Ticket\Note;

use App\Dto\Odoo\OdooMessage;
use App\Dto\Ticket\PostedNoteChange;
use App\Dto\Ticket\TicketDraftRequest;
use App\Dto\Ticket\TicketText;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Exception\Odoo\OdooUnauthorizedException;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooClient;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Markdown\FormattingLossDetector;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\Markdown\OdooMarkdownReader;
use App\Service\Ticket\OdooMessageReader;
use App\Service\Ticket\Outgoing\OdooMessageWriter;
use App\Service\Ticket\TicketEditor;
use Symfony\Component\HttpFoundation\Response;

/**
 * Changes own notes that are in Odoo. As with the texts of a ticket, a change made in Odoo in the moment between reading
 * and writing stays unnoticed.
 */
final readonly class TicketNoteEditor
{
    public function __construct(
        private OdooConfiguration $configuration,
        private OdooAccount $odooAccount,
        private OdooMessageReader $messageReader,
        private OdooMessageWriter $messageWriter,
        private EditableNotes $editableNotes,
        private OdooMarkdownReader $markdownReader,
        private OdooHtmlWriter $htmlWriter,
        private FormattingLossDetector $lossDetector,
        private TicketEditor $ticketEditor,
    ) {
    }

    /**
     * @throws ApiProblemException if the user may not change the message
     * @throws OdooException
     */
    public function getText(User $user, TicketType $type, int $odooId, int $messageId): TicketText
    {
        $note = $this->read($this->odooAccount->createClient($user), $user, $type, $odooId, $messageId);
        $text = $this->markdownReader->toMarkdown($note->html);

        return new TicketText(mb_strlen($text) > TicketDraftRequest::MAX_TEXT_LENGTH ? null : $text, $note->getHash(), $this->lossDetector->detect($note->html));
    }

    /**
     * @throws ApiProblemException if nothing was written, or it is not known whether it was
     * @throws OdooException
     */
    public function change(User $user, TicketType $type, int $odooId, int $messageId, PostedNoteChange $change): void
    {
        $this->configuration->requireWriting();
        $this->ticketEditor->getEditableEntry($user, $type, $odooId);
        $client = $this->odooAccount->createClient($user);
        $note = $this->read($client, $user, $type, $odooId, $messageId);

        if ($note->getHash() !== $change->hash) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'note_changed', 'The note was changed in Odoo meanwhile.');
        }

        $text = trim($change->text);

        if ($text === $this->markdownReader->toMarkdown($note->html)) {
            return;
        }

        if (!$change->acceptFormattingLoss && [] !== $this->lossDetector->detect($note->html)) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'formatting_loss', 'The change would lose formatting.');
        }

        try {
            $this->messageWriter->change($client, $messageId, $this->htmlWriter->fromMarkdown($text));
        } catch (OdooRejectedException $exception) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'change_rejected', $exception->reason, $exception);
        } catch (OdooUnauthorizedException $exception) {
            throw $exception;
        } catch (OdooException $exception) {
            if (!$this->hasArrived($client, $type, $odooId, $note)) {
                throw new ApiProblemException(Response::HTTP_BAD_GATEWAY, 'change_unclear', 'Odoo did not confirm the change.', $exception);
            }
        }

        $this->ticketEditor->recordActivity($user, $type, $odooId);
    }

    private function read(OdooClient $client, User $user, TicketType $type, int $odooId, int $messageId): OdooMessage
    {
        $message = $this->messageReader->find($client, $type, $odooId, $messageId);

        return $message instanceof OdooMessage && [] !== $this->editableNotes->findIds($user, [$message])
            ? $message
            : throw new ApiProblemException(Response::HTTP_CONFLICT, 'note_not_editable', 'The note cannot be changed here.');
    }

    private function hasArrived(OdooClient $client, TicketType $type, int $odooId, OdooMessage $previous): bool
    {
        try {
            $current = $this->messageReader->find($client, $type, $odooId, $previous->id);
        } catch (OdooException) {
            return false;
        }

        return $current instanceof OdooMessage && $current->getHash() !== $previous->getHash();
    }
}
