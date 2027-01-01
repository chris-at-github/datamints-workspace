<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\McpCall;
use App\Entity\TicketDraft;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Mcp\McpCallLog;
use App\Service\Ticket\Claude\ClaudeDrafts;
use App\Service\Ticket\TicketReleases;
use Mcp\Exception\ToolCallException;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs a tool for the user of the token. Claude only gets the message of a ToolCallException, so expected errors become one.
 */
final readonly class McpToolRunner
{
    // What to do about an error, by its code. "%s" is the address of the workspace.
    private const array HINTS = [
        'ticket_not_released' => 'Ask for it with request_ticket_release.',
        'odoo_key_missing' => 'The user has to store an API key first: %s/settings',
        'odoo_key_rejected' => 'The user has to store a new API key: %s/settings',
        'odoo_unreachable' => 'Tell the user and try again later.',
        'odoo_writing_disabled' => 'Tell the user. This cannot be changed from here.',
        'ticket_changed' => 'Nothing was written. Read the ticket again and work on its current text. Older texts can then only be restored by the user, in the workspace.',
        'note_changed' => 'Nothing was written. Read the note again and work on its current text.',
        'note_not_editable' => 'Only internal notes of the user can be changed, without images and mentions.',
        'formatting_loss' => 'Nothing was written. Tell the user what would be lost, and set acceptFormattingLoss only if they agree.',
        'change_unclear' => 'Read it again before you do anything else, the change may have arrived.',
        'text_not_empty' => 'A complete rewrite is one passage with the whole old text.',
        'passage_not_found' => 'Nothing was written. Copy the passage exactly from read_ticket, read the ticket again if needed.',
        'passage_ambiguous' => 'Nothing was written. Name a longer passage that occurs only once.',
        'note_unclear' => 'Send exactly the same text again after a minute, the workspace then checks whether the note exists. Do not reword it.',
        'note_may_be_posting' => 'Send exactly the same text again after a minute.',
        'other_note_unclear' => 'Send that note again first, with exactly the same text. If you no longer have it, the user can clear it up in the workspace: %s/tickets',
        'creation_unclear' => 'The user has to say in the workspace whether it exists: %s/tickets. Until then create no other subtask below this task.',
        'draft_locked' => 'For a subtask: another call may be creating it, send exactly the same again after a minute. For a draft: tell the user.',
        'upload_not_found' => 'Get a new address with prepare_upload and send the file again.',
        'files_differ' => 'Nothing was written. Files cannot be added to a note that exists. Repeat the note with its first files, or write another text for the others.',
        'draft_not_found' => 'The user may have deleted it. Use list_drafts.',
        'draft_archived' => 'Nothing was done. Only the user can restore it: %s/tickets/archive',
        'draft_is_ticket' => 'Nothing was done. Work on the ticket with read_ticket, change_ticket and post_note. Ask with request_ticket_release if it is not released.',
        'draft_outdated' => 'Nothing was changed. Read the draft again and work on its current version. If your last call failed, its change may already be there.',
        'draft_exists' => 'Change that draft with change_draft, or use another title if the user wants a second ticket.',
        'ticket_not_read' => 'Send exactly the same again later, this does not create a second one.',
        'message_exists' => 'Nothing was created. Read it with read_customer_message. Change it only if you wrote it or the user asks for it.',
        'message_outdated' => 'Nothing was changed. Read it again with read_customer_message and work on its current text. If the user has changed it, ask them first.',
        'message_locked' => 'Nothing was changed. The user is sending it, or has to check in the workspace whether it arrived.',
        'message_format' => 'Nothing was saved. Possible are paragraphs, lists, bold, italic and links.',
        'attachment_internal' => 'Nothing was saved. Set acceptInternalAttachments only if the user named this file.',
        'attachment_not_found' => 'The ids are in read_ticket.',
        'stage_unavailable' => 'Nothing was written. read_ticket and read_customer_message name the possible stages.',
        'stage_differs' => 'Nothing was written. Repeat the note with its first stage, or write another text. A stage alone cannot be changed here.',
        'revision_not_found' => 'Texts are kept for a day.',
    ];

    public function __construct(
        private Security $security,
        private TicketReleases $releases,
        private ClaudeDrafts $drafts,
        private McpCallLog $log,
        private ClockInterface $clock,
        #[Autowire(env: 'FRONTEND_URL')]
        private string $frontendUrl,
    ) {
    }

    /**
     * @template T
     *
     * @param \Closure(User): T $tool
     *
     * @return T
     */
    public function run(\Closure $tool): mixed
    {
        try {
            return $tool($this->getUser());
        } catch (OdooException $exception) {
            throw $this->toToolError(ApiProblemException::fromOdoo($exception));
        } catch (ApiProblemException $exception) {
            throw $this->toToolError($exception);
        }
    }

    /**
     * Also logs the call, whatever comes of it.
     *
     * @template T
     *
     * @param \Closure(User, McpCall): T $tool
     *
     * @return T
     */
    public function runLogged(string $name, string $number, \Closure $tool): mixed
    {
        return $this->run(function (User $user) use ($name, $number, $tool): mixed {
            $call = new McpCall($user, $name, $this->releases->findDigits($number) ?? $number, $this->clock->now());

            try {
                $answer = $tool($user, $call);
            } catch (OdooException|ApiProblemException $exception) {
                $problem = $exception instanceof OdooException ? ApiProblemException::fromOdoo($exception) : $exception;
                $call->setResult($problem->problemCode);
                $this->log->add($call);

                throw $problem;
            }

            $this->log->add($call);

            return $answer;
        });
    }

    /**
     * For a tool that needs a released ticket. Its use keeps the ticket in the list.
     *
     * @template T
     *
     * @param \Closure(User, TicketEntry): T $tool
     *
     * @return T
     */
    public function runWithTicket(string $name, string $number, ?TicketType $type, \Closure $tool): mixed
    {
        return $this->runLogged($name, $number, function (User $user, McpCall $call) use ($number, $type, $tool): mixed {
            $entry = $this->releases->get($user, $number, $type);
            $call->setTicket($entry->getTicket());
            $answer = $tool($user, $entry);
            $entry->recordActivity($this->clock->now());

            return $answer;
        });
    }

    /**
     * For a tool that writes to a released ticket. The call is stored before anything is written, so not even a crash
     * leaves a change without a trace.
     *
     * @template T
     *
     * @param \Closure(User, TicketEntry, McpCall): T $tool
     *
     * @return T
     */
    public function runWriting(string $name, string $number, ?TicketType $type, \Closure $tool): mixed
    {
        return $this->runLogged($name, $number, function (User $user, McpCall $call) use ($number, $type, $tool): mixed {
            $entry = $this->releases->get($user, $number, $type);
            $call->setTicket($entry->getTicket());
            $call->setResult(McpCall::STARTED);
            $this->log->add($call);
            $answer = $tool($user, $entry, $call);
            $call->setResult(McpCall::OK);
            $entry->recordActivity($this->clock->now());

            return $answer;
        });
    }

    /**
     * For a tool that works on an open draft, which needs no release. A call that changes it is stored before.
     *
     * @template T
     *
     * @param \Closure(User, TicketDraft, McpCall): T $tool
     *
     * @return T
     */
    public function runWithDraft(string $name, int $id, bool $isWriting, \Closure $tool): mixed
    {
        return $this->runLogged($name, 'draft '.$id, function (User $user, McpCall $call) use ($id, $isWriting, $tool): mixed {
            $draft = $this->drafts->get($user, $id);
            $call->setDraft($draft);

            if ($isWriting) {
                $call->setResult(McpCall::STARTED);
                $this->log->add($call);
            }

            $answer = $tool($user, $draft, $call);
            $call->setResult(McpCall::OK);

            return $answer;
        });
    }

    private function getUser(): User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : throw new \LogicException('The firewall lets nobody in without a token.');
    }

    private function toToolError(ApiProblemException $exception): ToolCallException
    {
        $hint = self::HINTS[$exception->problemCode] ?? '';

        return new ToolCallException(trim($exception->getMessage().' '.str_replace('%s', rtrim($this->frontendUrl, '/'), $hint)), previous: $exception);
    }
}
