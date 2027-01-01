<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Ticket\File\FileUploads;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapUploadedFile;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Takes the files Claude Code sends with curl. The token in the address is the only permission it needs.
 */
final class FileUploadController extends AbstractController
{
    public function __construct(
        private readonly FileUploads $uploads,
    ) {
    }

    #[Route('/api/file-uploads/{token}', name: 'api_file_upload', requirements: ['token' => '[\w-]{43}'], methods: ['POST'])]
    public function receive(string $token, #[MapUploadedFile] ?UploadedFile $file): JsonResponse
    {
        return $this->json($this->uploads->receive($token, $file), Response::HTTP_CREATED);
    }
}
