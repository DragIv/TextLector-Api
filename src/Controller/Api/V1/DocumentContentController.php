<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Entity\User;
use App\Service\DocumentContentService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnsupportedMediaTypeHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/v1/documents/{id}/content', format: 'json')]
final class DocumentContentController
{
    private const int MAX_BYTES = 5 * 1024 * 1024;

    #[Route('', methods: ['PUT'])]
    public function put(string $id, Request $request, #[CurrentUser] User $user, DocumentContentService $contents): Response
    {
        $type = strtolower(trim(explode(';', $request->headers->get('Content-Type', ''), 2)[0]));
        if ($type !== 'application/octet-stream') {
            throw new UnsupportedMediaTypeHttpException('Use application/octet-stream for document content.');
        }
        if ((int) $request->headers->get('Content-Length', '0') > self::MAX_BYTES) {
            throw new HttpException(413, 'Document content exceeds 5 MiB.');
        }

        $stream = $request->getContent(true);
        try {
            $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
        } finally {
            fclose($stream);
        }
        if ($bytes === false || $bytes === '') {
            throw new BadRequestHttpException('Document content is empty or unreadable.');
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new HttpException(413, 'Document content exceeds 5 MiB.');
        }

        $contents->put($user, $id, $bytes);

        return new Response(status: 204, headers: ['Cache-Control' => 'no-store']);
    }

    #[Route('', methods: ['GET'])]
    public function get(string $id, #[CurrentUser] User $user, DocumentContentService $contents): Response
    {
        return new Response($contents->get($user, $id), headers: [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store',
        ]);
    }
}
