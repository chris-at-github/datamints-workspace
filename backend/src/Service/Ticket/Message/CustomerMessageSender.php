<?php

declare(strict_types=1);

namespace App\Service\Ticket\Message;

use App\Dto\Ticket\MessageSending;
use App\Dto\Ticket\MessageSendingRequest;
use App\Dto\Ticket\MessageSendingResult;
use App\Dto\Ticket\StageOption;
use App\Dto\Ticket\TicketAttachment;
use App\Dto\Ticket\WaitingFile;
use App\Entity\CustomerMessage;
use App\Entity\OutgoingMessage;
use App\Entity\User;
use App\Enum\OutgoingState;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Repository\CustomerMessageRepository;
use App\Service\Odoo\OdooAccount;
use App\Service\Odoo\OdooClient;
use App\Service\Odoo\OdooConfiguration;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\OdooHtmlCleaner;
use App\Service\Ticket\Outgoing\OutgoingMessagePoster;
use App\Service\Ticket\Stage\OdooStageReader;
use App\Service\Ticket\Stage\OpenSubtasks;
use App\Service\Ticket\Stage\StageChoice;
use App\Service\Ticket\TicketEditor;
use App\Service\Ticket\TicketViewer;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends a message to the customer after the user has confirmed it.
 */
final readonly class CustomerMessageSender
{
    public function __construct(
        private OdooConfiguration $configuration,
        private OdooAccount $odooAccount,
        private CustomerMessages $messages,
        private CustomerMessageRepository $messageRepository,
        private OdooRecipientReader $recipientReader,
        private OdooStageReader $stageReader,
        private StageChoice $stageChoice,
        private OpenSubtasks $openSubtasks,
        private TicketViewer $viewer,
        private TicketEditor $editor,
        private OutgoingMessagePoster $poster,
        private OdooHtmlWriter $htmlWriter,
        private OdooHtmlCleaner $htmlCleaner,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws ApiProblemException if the message cannot be sent
     * @throws OdooException
     */
    public function getSending(User $user, int $id): MessageSending
    {
        return $this->read($this->odooAccount->createClient($user), $this->getWaiting($user, $id));
    }

    /**
     * Does nothing if the message is in Odoo already, e.g. because the browser lost the answer.
     *
     * @throws ApiProblemException if the message was not sent, or it is not known whether it was
     * @throws OdooException
     */
    public function send(User $user, int $id, MessageSendingRequest $request): MessageSendingResult
    {
        $this->configuration->requireWriting();

        if (OutgoingState::Posted === $this->messages->get($user, $id)->getState($this->clock->now())) {
            return new MessageSendingResult(true, null);
        }

        $message = $this->getWaiting($user, $id);
        $client = $this->odooAccount->createClient($user);
        $sending = $this->read($client, $message);

        if ($sending->state !== $request->state) {
            throw $this->createChangedException();
        }

        if ([] === $sending->recipients) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'message_without_recipients', 'Nobody would get the message.');
        }

        if (null !== $request->stage && !array_any($sending->stage->options, static fn (StageOption $option): bool => $option->id === $request->stage)) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'stage_unavailable', 'The ticket cannot go to this stage.');
        }

        $version = $message->getVersion();
        $this->poster->send($client, $message, function (OutgoingMessage $message) use ($version, $sending, $request): ?ApiProblemException {
            // Changed while Odoo was asked.
            if (!$message instanceof CustomerMessage || $message->getVersion() !== $version || $this->getFileIds($this->messages->getFiles($message)) !== $this->getFileIds($sending->files)) {
                return $this->createChangedException();
            }

            $message->chooseStage($request->stage, $sending->stage->current?->id);

            return null;
        });

        return new MessageSendingResult(true, $this->poster->changeStage($client, $message));
    }

    /**
     * Asks Odoo for a message whose answer got lost. One that never arrived becomes a draft again, it is not sent by itself.
     *
     * @throws ApiProblemException if Odoo may still be working on it
     * @throws OdooException
     */
    public function check(User $user, int $id): MessageSendingResult
    {
        $message = $this->messages->get($user, $id);
        $client = $this->odooAccount->createClient($user);

        if ($this->poster->recover($client, $message)) {
            return new MessageSendingResult(true, $this->poster->changeStage($client, $message));
        }

        $this->entityManager->wrapInTransaction(function () use ($user, $id): void {
            $message = $this->messageRepository->lockOneOfUser($user, $id);
            $now = $this->clock->now();

            // Somebody else may have checked and sent it meanwhile.
            if (OutgoingState::Unclear === $message?->getState($now) && !$message->mayBePosting($now)) {
                $message->stopPosting();
            }
        });

        return new MessageSendingResult(false, null);
    }

    private function getWaiting(User $user, int $id): CustomerMessage
    {
        $message = $this->messages->get($user, $id);
        $this->editor->getEditableEntry($user, $message->getTicket()->getType(), $message->getTicket()->getOdooId());

        return OutgoingState::Waiting === $message->getState($this->clock->now())
            ? $message
            : throw new ApiProblemException(Response::HTTP_CONFLICT, 'message_locked', 'The message may already be in Odoo.');
    }

    private function read(OdooClient $client, CustomerMessage $message): MessageSending
    {
        $type = $message->getTicket()->getType();
        $odooId = $message->getTicket()->getOdooId();
        $chosenIds = $message->getLinkedAttachmentIds();
        $attachments = [] === $chosenIds ? [] : array_values(array_filter(
            $this->viewer->getConversation($message->getUser(), $type, $odooId)->attachments,
            static fn (TicketAttachment $attachment): bool => \in_array($attachment->id, $chosenIds, true),
        ));

        if (\count($attachments) !== \count($chosenIds)) {
            throw new ApiProblemException(Response::HTTP_CONFLICT, 'message_attachment_missing', 'Odoo no longer has an attachment of the message.');
        }

        $html = $this->htmlCleaner->clean($this->htmlWriter->fromMarkdown($message->getText()));
        $recipients = $this->recipientReader->read($client, $type, $odooId);
        $files = $this->messages->getFiles($message);
        $ticketStage = $this->stageReader->read($client, $type, $odooId);
        $stage = $this->stageChoice->select($ticketStage, $message->getProposedStage(), $this->openSubtasks->count($client, $type, $odooId, $ticketStage));
        $state = hash('sha256', json_encode([$message->getVersion(), $html, $recipients, $attachments, $files, $stage], \JSON_THROW_ON_ERROR));

        return new MessageSending($state, $html, $recipients, $attachments, $files, $stage);
    }

    /**
     * @param list<WaitingFile> $files
     *
     * @return list<int>
     */
    private function getFileIds(array $files): array
    {
        return array_map(static fn (WaitingFile $file): int => $file->id, $files);
    }

    private function createChangedException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_CONFLICT, 'message_changed', 'The message, its recipients or the ticket changed meanwhile.');
    }
}
