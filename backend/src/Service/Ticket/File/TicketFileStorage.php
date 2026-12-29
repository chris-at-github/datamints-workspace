<?php

declare(strict_types=1);

namespace App\Service\Ticket\File;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Local copies of files until Odoo has them. Their names are random, so a name from outside never becomes a path.
 */
final readonly class TicketFileStorage
{
    public function __construct(
        #[Autowire(env: 'resolve:TICKET_FILE_DIR')]
        private string $directory,
    ) {
    }

    /**
     * @return string the name of the local copy
     */
    public function store(UploadedFile $file): string
    {
        $name = bin2hex(random_bytes(16));
        $file->move($this->directory, $name);

        return $name;
    }

    /**
     * @return string|null null if the local copy is gone
     */
    public function read(string $name): ?string
    {
        $path = $this->getPath($name);
        $content = is_file($path) ? file_get_contents($path) : false;

        return false === $content ? null : $content;
    }

    /**
     * @param iterable<string> $names
     */
    public function delete(iterable $names): void
    {
        foreach ($names as $name) {
            $path = $this->getPath($name);

            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    private function getPath(string $name): string
    {
        return $this->directory.'/'.$name;
    }
}
