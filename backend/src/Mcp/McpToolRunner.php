<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Entity\McpCall;
use App\Entity\TicketEntry;
use App\Entity\User;
use App\Enum\TicketType;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Service\Mcp\McpCallLog;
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
    ];

    public function __construct(
        private Security $security,
        private TicketReleases $releases,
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
