<?php

declare(strict_types=1);

namespace App\Service\Ticket\File;

use App\Entity\TicketFile;
use App\Exception\ApiProblemException;
use App\Exception\Odoo\OdooException;
use App\Exception\Odoo\OdooRejectedException;
use App\Service\Odoo\OdooClient;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends the local copy of a file to Odoo, where it stays hidden until a note takes it over.
 */
final readonly class TicketFileUploader
{
    public function __construct(
        private OdooFileWriter $writer,
        private TicketFileStorage $storage,
    ) {
    }

    /**
     * @return int the id of the attachment
     *
     * @throws ApiProblemException if the file certainly did not arrive, with its name and the reason
     * @throws OdooException
     */
    public function upload(OdooClient $client, TicketFile $file): int
    {
        $content = $this->storage->read($file->getStorageName())
            ?? throw $this->createRefusal($file, 'The local copy is missing, add the file again.');

        try {
            return $this->writer->create($client, $file->getName(), $file->getMimeType(), $content);
        } catch (OdooRejectedException $exception) {
            throw $this->createRefusal($file, $exception->reason, $exception);
        }
    }

    private function createRefusal(TicketFile $file, string $reason, ?\Throwable $previous = null): ApiProblemException
    {
        return new ApiProblemException(Response::HTTP_UNPROCESSABLE_ENTITY, 'files_rejected', \sprintf('%s: %s', $file->getName(), $reason), $previous);
    }
}
