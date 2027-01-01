<?php

declare(strict_types=1);

namespace App\Service\Ticket\Message;

use App\Dto\Ticket\CustomerMessageChange;
use App\Dto\Ticket\CustomerMessageDetails;
use App\Dto\Ticket\CustomerMessageRequest;
use App\Dto\Ticket\MessagePreview;
use App\Dto\Ticket\WaitingFile;
use App\Entity\CustomerMessage;
use App\Entity\Ticket;
use App\Entity\TicketFile;
use App\Entity\User;
use App\Enum\OutgoingState;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Repository\CustomerMessageRepository;
use App\Repository\TicketFileRepository;
use App\Repository\TicketRepository;
use App\Service\Ticket\File\TicketFileStorage;
use App\Service\Ticket\Markdown\OdooHtmlWriter;
use App\Service\Ticket\OdooHtmlCleaner;
use App\Service\Ticket\TicketEditor;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * The messages to customers a user is preparing, one per ticket. Nothing here reaches Odoo.
 */
final readonly class CustomerMessages
{
    public function __construct(
        private TicketEditor $editor,
        private MessageFormat $format,
        private OdooHtmlWriter $htmlWriter,
        private OdooHtmlCleaner $htmlCleaner,
        private TicketFileStorage $storage,
        private CustomerMessageRepository $messageRepository,
        private TicketFileRepository $fileRepository,
        private TicketRepository $ticketRepository,
        private EntityManagerInterface $entityManager,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Also for a ticket that is archived or no longer in the list, its message would be lost otherwise.
     */
    public function findOfTicket(User $user, TicketType $type, int $odooId): ?CustomerMessageDetails
    {
        $ticket = $this->ticketRepository->findByOdooId($type, $odooId);
        $message = $ticket instanceof Ticket ? $this->messageRepository->findUnposted($user, $ticket) : null;

        return $message instanceof CustomerMessage ? $this->toDetails($message) : null;
    }

    /**
     * @throws ApiProblemException if the ticket cannot be changed, has a message already, or the text has other formatting
     */
    public function create(User $user, TicketType $type, int $odooId, CustomerMessageRequest $request): CustomerMessageDetails
    {
        $entry = $this->editor->getEditableEntry($user, $type, $odooId);
        $this->checkFormat($request->text);
        // Two requests at once would both find no message, so the second one waits here.
        $message = $this->entityManager->wrapInTransaction(function () use ($user, $entry, $request): ?CustomerMessage {
            $this->entityManager->refresh($entry, LockMode::PESSIMISTIC_WRITE);

            if ($this->messageRepository->findUnposted($user, $entry->getTicket()) instanceof CustomerMessage) {
                return null;
            }

            $message = new CustomerMessage($user, $entry->getTicket(), trim($request->text), \sprintf('<%s.message@datamints-workspace>', bin2hex(random_bytes(16))), $this->clock->now());
            $message->proposeStage($request->proposedStage);
            $entry->recordActivity($this->clock->now());
            $this->entityManager->persist($message);

            return $message;
        });

        return $this->toDetails($message ?? throw new ApiProblemException(Response::HTTP_CONFLICT, 'message_exists', 'The ticket already has a message that is not sent.'));
    }

    /**
     * @throws ApiProblemException if the message or its ticket cannot be changed, or the text has other formatting
     */
    public function change(User $user, int $id, CustomerMessageChange $change): CustomerMessageDetails
    {
        $ticket = $this->get($user, $id)->getTicket();
        $this->editor->getEditableEntry($user, $ticket->getType(), $ticket->getOdooId());
        $this->checkFormat($change->text);

        $message = $this->whileWaiting($user, $id, $change->version, static function (CustomerMessage $message) use ($change): void {
            $message->change(trim($change->text), array_values(array_unique($change->attachmentIds)));
            $message->proposeStage($change->proposedStage);
        });

        return $this->toDetails($message);
    }

    /**
     * @throws ApiProblemException if the message is unknown, changed meanwhile, or may be in Odoo
     */
    public function discard(User $user, int $id, int $version): void
    {
        $storageNames = [];
        $this->whileWaiting($user, $id, $version, function (CustomerMessage $message) use (&$storageNames): void {
            foreach ($this->fileRepository->findOfMessage($message) as $file) {
                $storageNames[] = $file->getStorageName();
                $this->entityManager->remove($file);
            }

            $this->entityManager->remove($message);
        });
        $this->storage->delete($storageNames);
    }

    public function preview(string $text): MessagePreview
    {
        return new MessagePreview($this->htmlCleaner->clean($this->htmlWriter->fromMarkdown($text)), $this->format->findForbidden($text));
    }

    /**
     * @throws ApiProblemException if the message is unknown
     */
    public function get(User $user, int $id): CustomerMessage
    {
        return $this->messageRepository->findOneOfUser($user, $id) ?? throw $this->createNotFoundException();
    }

    /**
     * @return list<WaitingFile>
     */
    public function getFiles(CustomerMessage $message): array
    {
        $now = $this->clock->now();

        return array_map(static fn (TicketFile $file): WaitingFile => WaitingFile::fromFile($file, $now), $this->fileRepository->findOfMessage($message));
    }

    private function toDetails(CustomerMessage $message): CustomerMessageDetails
    {
        $state = $message->getState($this->clock->now());

        return new CustomerMessageDetails(
            (int) $message->getId(),
            $message->getVersion(),
            $message->getText(),
            $message->getLinkedAttachmentIds(),
            $this->getFiles($message),
            $message->getProposedStage(),
            $state,
            OutgoingState::Waiting === $state ? null : $message->getPostingEndsAt(),
        );
    }

    private function checkFormat(string $text): void
    {
        $forbidden = $this->format->findForbidden($text);

        if ([] !== $forbidden) {
            throw new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'message_format', \sprintf('A message cannot have: %s.', implode(', ', $forbidden)));
        }
    }

    /**
     * Changes a message that is certainly not in Odoo.
     *
     * @param \Closure(CustomerMessage): void $change
     */
    private function whileWaiting(User $user, int $id, int $version, \Closure $change): CustomerMessage
    {
        // An exception within the transaction would close the entity manager.
        $result = $this->entityManager->wrapInTransaction(function () use ($user, $id, $version, $change): CustomerMessage|ApiProblemException {
            $message = $this->messageRepository->lockOneOfUser($user, $id);

            if (!$message instanceof CustomerMessage) {
                return $this->createNotFoundException();
            }

            if (OutgoingState::Waiting !== $message->getState($this->clock->now())) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'message_locked', 'The message may already be in Odoo.');
            }

            if ($message->getVersion() !== $version) {
                return new ApiProblemException(Response::HTTP_CONFLICT, 'message_outdated', 'The message was changed elsewhere.');
            }

            $change($message);

            return $message;
        });

        return $result instanceof ApiProblemException ? throw $result : $result;
    }

    private function createNotFoundException(): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_NOT_FOUND, 'message_not_found', 'There is no such message.');
    }
}
