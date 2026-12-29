<?php

declare(strict_types=1);

namespace App\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

#[AsEventListener(priority: -1)]
final class ApiErrorListener
{
    public function __invoke(ExceptionEvent $event): void
    {
        $path = rawurldecode($event->getRequest()->getPathInfo());
        if (!$event->isMainRequest() || ($path !== '/v1' && !str_starts_with($path, '/v1/'))) {
            return;
        }

        $exception = $event->getThrowable();
        $status = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        $headers = $exception instanceof HttpExceptionInterface ? $exception->getHeaders() : [];
        $code = match ($status) {
            400 => 'bad_request',
            401 => 'unauthorized',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            413 => 'payload_too_large',
            415 => 'unsupported_media_type',
            422 => 'validation_failed',
            429 => 'too_many_requests',
            500 => 'internal_error',
            default => 'http_'.$status,
        };

        $message = Response::$statusTexts[$status] ?? 'Request failed.';
        if ($status < 500 && !in_array($status, [403, 404, 405], true) && $exception->getMessage() !== '') {
            $message = $exception->getMessage();
        }

        $response = new JsonResponse(null, $status, $headers);
        $response->headers->set('Content-Type', 'application/json');
        $response->headers->set('Cache-Control', 'no-store');
        $response->setEncodingOptions(JsonResponse::DEFAULT_ENCODING_OPTIONS | JSON_INVALID_UTF8_SUBSTITUTE);
        $response->setData(['code' => $code, 'message' => $message]);
        $event->setResponse($response);
    }
}
