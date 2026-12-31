<?php

namespace Pterodactyl\BlueprintFramework\Extensions\fpmcp\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Models\ApiKey;
use Illuminate\Http\JsonResponse;
use Pterodactyl\Http\Controllers\Controller;
use Pterodactyl\BlueprintFramework\Extensions\fpmcp\Services\ToolService;
use Pterodactyl\BlueprintFramework\Extensions\fpmcp\Services\ToolException;
use Pterodactyl\BlueprintFramework\Extensions\fpmcp\Services\ProtocolException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class McpController extends Controller
{
    private const MODERN_VERSION = '2026-07-28';
    private const LEGACY_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    private const META_VERSION = 'io.modelcontextprotocol/protocolVersion';
    private const META_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';
    private const META_SERVER_INFO = 'io.modelcontextprotocol/serverInfo';

    private const INVALID_JSON = -32700;
    private const INVALID_REQUEST = -32600;
    private const METHOD_NOT_FOUND = -32601;
    private const INVALID_PARAMS = -32602;
    private const HEADER_MISMATCH = -32020;
    private const UNSUPPORTED_VERSION = -32022;

    public function __construct(private ToolService $tools)
    {
    }

    public function handle(Request $request): JsonResponse|Response
    {
        $this->checkOrigin($request);
        $this->checkApiKey($request);

        $id = null;
        try {
            $message = $this->readMessage($request);
            $id = $message['id'] ?? null;

            if ($id === null) {
                return response('', 202);
            }

            if ($this->isModern($request, $message)) {
                $this->checkModernRequest($request, $message);
                $result = $this->handleModern($message);
            } else {
                $result = $this->handleLegacy($message);
            }

            return $this->jsonResponse(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
        } catch (ProtocolException $exception) {
            return $this->errorResponse($id, $exception);
        }
    }

    private function checkOrigin(Request $request): void
    {
        $origin = $request->header('Origin');
        if ($origin === null) {
            return;
        }

        $panelUrl = parse_url(config('app.url'));
        $panelOrigin = $panelUrl['scheme'] . '://' . $panelUrl['host'];
        if (isset($panelUrl['port'])) {
            $panelOrigin .= ':' . $panelUrl['port'];
        }

        if ($origin !== $panelOrigin && $origin !== 'https://claude.ai') {
            throw new AccessDeniedHttpException('This origin is not allowed.');
        }
    }

    private function checkApiKey(Request $request): void
    {
        $token = $request->user()->currentAccessToken();
        if (!$token instanceof ApiKey || $token->key_type !== ApiKey::TYPE_ACCOUNT) {
            throw new AccessDeniedHttpException('A client API key is required.');
        }
    }

    // The raw body is used because the panel trims the values in $request->input().
    private function readMessage(Request $request): array
    {
        $message = json_decode($request->getContent(), true);
        if (!is_array($message)) {
            throw new ProtocolException(self::INVALID_JSON, 'The request body is not a JSON object.');
        }

        $isResponse = isset($message['result']) || isset($message['error']);
        $hasMethod = isset($message['method']) && is_string($message['method']);
        if (($message['jsonrpc'] ?? null) !== '2.0' || (!$hasMethod && !$isResponse)) {
            throw new ProtocolException(self::INVALID_REQUEST, 'The request body is not a valid JSON-RPC message.');
        }

        if ($isResponse) {
            return [];
        }

        if (array_key_exists('id', $message) && !is_string($message['id']) && !is_int($message['id'])) {
            throw new ProtocolException(self::INVALID_REQUEST, 'The request id must be a string or an integer.');
        }

        if (!is_array($message['params'] ?? [])) {
            throw new ProtocolException(self::INVALID_PARAMS, 'The params field must be an object.');
        }

        return $message;
    }

    private function isModern(Request $request, array $message): bool
    {
        if (isset($message['params']['_meta'][self::META_VERSION])) {
            return true;
        }

        if ($message['method'] === 'initialize') {
            return false;
        }

        $version = $request->header('MCP-Protocol-Version');

        return $version !== null && !in_array($version, self::LEGACY_VERSIONS, true);
    }

    private function checkModernRequest(Request $request, array $message): void
    {
        $meta = $message['params']['_meta'] ?? [];
        $version = $meta[self::META_VERSION] ?? null;
        $headerVersion = $request->header('MCP-Protocol-Version');

        if ($version !== null && $version !== $headerVersion) {
            throw new ProtocolException(self::HEADER_MISMATCH, 'The MCP-Protocol-Version header does not match the request body.');
        }

        if ($headerVersion !== self::MODERN_VERSION) {
            throw new ProtocolException(self::UNSUPPORTED_VERSION, 'Unsupported protocol version', 400, [
                'supported' => $this->supportedVersions(),
                'requested' => $headerVersion,
            ]);
        }

        if ($version === null || !is_array($meta[self::META_CAPABILITIES] ?? null)) {
            throw new ProtocolException(self::INVALID_PARAMS, 'The request is missing required _meta fields.');
        }

        if ($request->header('Mcp-Method') !== $message['method']) {
            throw new ProtocolException(self::HEADER_MISMATCH, 'The Mcp-Method header does not match the request body.');
        }

        if ($message['method'] === 'tools/call' && $this->nameHeader($request) !== ($message['params']['name'] ?? null)) {
            throw new ProtocolException(self::HEADER_MISMATCH, 'The Mcp-Name header does not match the request body.');
        }
    }

    private function nameHeader(Request $request): string
    {
        $name = $request->header('Mcp-Name', '');
        if (str_starts_with($name, '=?base64?') && str_ends_with($name, '?=')) {
            return (string) base64_decode(substr($name, 9, -2), true);
        }

        return $name;
    }

    private function handleModern(array $message): array
    {
        $result = match ($message['method']) {
            'server/discover' => [
                'supportedVersions' => $this->supportedVersions(),
                'capabilities' => ['tools' => new \stdClass()],
                'ttlMs' => 0,
                'cacheScope' => 'private',
            ],
            'tools/list' => [
                'tools' => $this->tools->enabledTools(),
                'ttlMs' => 0,
                'cacheScope' => 'private',
            ],
            'tools/call' => $this->callTool($message),
            default => throw new ProtocolException(self::METHOD_NOT_FOUND, 'Method not found', 404),
        };

        $result['resultType'] = 'complete';
        $result['_meta'] = [self::META_SERVER_INFO => $this->serverInfo()];

        return $result;
    }

    private function handleLegacy(array $message): array|\stdClass
    {
        return match ($message['method']) {
            'initialize' => $this->initialize($message),
            'ping' => new \stdClass(),
            'tools/list' => ['tools' => $this->tools->enabledTools()],
            'tools/call' => $this->callTool($message),
            default => throw new ProtocolException(self::METHOD_NOT_FOUND, 'Method not found', 200),
        };
    }

    private function initialize(array $message): array
    {
        $version = $message['params']['protocolVersion'] ?? null;
        if (!in_array($version, self::LEGACY_VERSIONS, true)) {
            $version = self::LEGACY_VERSIONS[0];
        }

        return [
            'protocolVersion' => $version,
            'capabilities' => ['tools' => new \stdClass()],
            'serverInfo' => $this->serverInfo(),
        ];
    }

    private function callTool(array $message): array
    {
        $name = $message['params']['name'] ?? null;
        $arguments = $message['params']['arguments'] ?? [];

        if (!is_string($name) || !is_array($arguments)) {
            throw new ProtocolException(self::INVALID_PARAMS, 'The tool name or arguments are not valid.');
        }

        $enabledNames = array_column($this->tools->enabledTools(), 'name');
        if (!in_array($name, $enabledNames, true)) {
            throw new ProtocolException(self::INVALID_PARAMS, 'Unknown tool: ' . $name, 200);
        }

        try {
            $text = $this->tools->call($name, $arguments);
            $isError = false;
        } catch (ToolException $exception) {
            $text = $exception->getMessage();
            $isError = true;
        }

        return [
            'content' => [['type' => 'text', 'text' => $text]],
            'isError' => $isError,
        ];
    }

    private function supportedVersions(): array
    {
        return [self::MODERN_VERSION, ...self::LEGACY_VERSIONS];
    }

    private function serverInfo(): array
    {
        return ['name' => 'fpmcp', 'title' => 'FirePlox MCP', 'version' => '{version}'];
    }

    private function errorResponse(string|int|null $id, ProtocolException $exception): JsonResponse
    {
        $error = ['code' => $exception->getCode(), 'message' => $exception->getMessage()];
        if ($exception->data !== []) {
            $error['data'] = $exception->data;
        }

        $body = ['jsonrpc' => '2.0', 'error' => $error];
        if ($id !== null) {
            $body['id'] = $id;
        }

        return $this->jsonResponse($body, $exception->httpStatus);
    }

    private function jsonResponse(array $body, int $status = 200): JsonResponse
    {
        return new JsonResponse($body, $status, [], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
