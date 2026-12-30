<?php

declare(strict_types=1);

namespace App\Service\Ai;

use App\Dto\Ai\AiAnswer;
use App\Entity\User;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * What the AI was used for, one JSON object per line. All users share one key, so the costs are only traceable here.
 * Never contains the texts. A file of its own, because the default logger only keeps errors.
 */
final readonly class AiUsageLog
{
    public function __construct(
        #[Autowire('%kernel.logs_dir%/ai.%kernel.environment%.log')]
        private string $path,
        private ClockInterface $clock,
        private LoggerInterface $logger,
    ) {
    }

    public function record(User $user, string $purpose, AiAnswer $answer, float $seconds): void
    {
        $line = json_encode([
            'time' => $this->clock->now()->format(\DATE_ATOM),
            'user' => $user->getId(),
            'purpose' => $purpose,
            'model' => $answer->model,
            'inputTokens' => $answer->inputTokens,
            'outputTokens' => $answer->outputTokens,
            'seconds' => round($seconds, 1),
        ], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);

        // The answer is already paid for, so a missing line must not lose it. In debug mode PHP warnings are exceptions.
        try {
            $directory = \dirname($this->path);
            $isWritten = (is_dir($directory) || mkdir($directory, recursive: true)) && false !== file_put_contents($this->path, $line."\n", \FILE_APPEND | \LOCK_EX);
        } catch (\ErrorException) {
            $isWritten = false;
        }

        if (!$isWritten) {
            $this->logger->error('The usage of the AI could not be logged.', ['path' => $this->path]);
        }
    }
}
