<?php

declare(strict_types=1);

namespace App\Dto\Ticket;

use App\Entity\TicketFile;
use App\Enum\TicketFileState;

/**
 * An attached file that is not in Odoo yet.
 */
final readonly class WaitingFile
{
    public function __construct(
        public int $id,
        public string $name,
        public string $mimeType,
        // In bytes.
        public int $size,
        public TicketFileState $state,
    ) {
    }

    public static function fromFile(TicketFile $file, \DateTimeImmutable $now): self
    {
        return new self((int) $file->getId(), $file->getName(), $file->getMimeType(), $file->getSize(), $file->getState($now));
    }
}
