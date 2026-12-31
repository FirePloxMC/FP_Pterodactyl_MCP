<?php

namespace Pterodactyl\BlueprintFramework\Extensions\fpmcp\Services;

use Illuminate\Http\Request;
use Illuminate\Contracts\Http\Kernel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends requests to the panel's own client API without leaving PHP. The API key of the
 * current user is passed along, so the panel applies its own permission checks, server
 * state checks, rate limit and activity log to every tool call.
 */
class PanelApi
{
    public function __construct(private Kernel $kernel)
    {
    }

    public function get(string $path, array $query = []): Response
    {
        return $this->send('GET', $path, $query);
    }

    public function post(string $path, array $query = [], string $body = '', string $contentType = 'application/json'): Response
    {
        return $this->send('POST', $path, $query, $body, $contentType);
    }

    public function getJson(string $path, array $query = []): array
    {
        return json_decode($this->get($path, $query)->getContent(), true);
    }

    private function send(string $method, string $path, array $query, string $body = '', string $contentType = 'application/json'): Response
    {
        $originalRequest = request();

        $url = $originalRequest->getSchemeAndHttpHost() . '/api/client' . $path;
        if ($query !== []) {
            $url .= '?' . http_build_query($query);
        }

        $panelRequest = Request::create($url, $method, [], [], [], [
            'REMOTE_ADDR' => $originalRequest->ip(),
            'HTTP_AUTHORIZATION' => $originalRequest->header('Authorization'),
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => $contentType,
        ], $body);

        try {
            $response = $this->kernel->handle($panelRequest);
        } finally {
            app()->instance('request', $originalRequest);
        }

        if (!$response->isSuccessful()) {
            throw new ToolException($this->errorMessage($response));
        }

        return $response;
    }

    private function errorMessage(Response $response): string
    {
        $body = json_decode((string) $response->getContent(), true);

        return $body['errors'][0]['detail'] ?? 'The panel returned HTTP ' . $response->getStatusCode() . '.';
    }
}
