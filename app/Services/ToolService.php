<?php

namespace Pterodactyl\BlueprintFramework\Extensions\fpmcp\Services;

use Pterodactyl\Models\Permission;

class ToolService
{
    private const MAX_READ_BYTES = 256 * 1024;

    public function __construct(
        private Settings $settings,
        private PanelApi $panel,
    ) {
    }

    public function enabledTools(): array
    {
        $tools = [];
        foreach ($this->definitions() as $definition) {
            if ($this->settings->isToolEnabled($definition['name'])) {
                $tools[] = $definition;
            }
        }

        return $tools;
    }

    public function call(string $name, array $arguments): string
    {
        return match ($name) {
            'list_servers' => $this->listServers($arguments),
            'get_server' => $this->getServer($arguments),
            'power_server' => $this->powerServer($arguments),
            'send_command' => $this->sendCommand($arguments),
            'list_files' => $this->listFiles($arguments),
            'read_file' => $this->readFile($arguments),
            'write_file' => $this->writeFile($arguments),
        };
    }

    private function listServers(array $arguments): string
    {
        $page = $arguments['page'] ?? 1;
        if (!is_int($page) || $page < 1) {
            throw new ToolException('The page argument must be a positive whole number.');
        }

        $result = $this->panel->getJson('', ['page' => $page]);

        $servers = [];
        foreach ($result['data'] as $server) {
            $servers[] = $this->serverSummary($server['attributes']);
        }

        return $this->toJson([
            'servers' => $servers,
            'page' => $page,
            'total_pages' => $result['meta']['pagination']['total_pages'],
        ]);
    }

    private function getServer(array $arguments): string
    {
        $path = $this->serverPath($arguments);
        $server = $this->panel->getJson($path)['attributes'];

        $details = $this->serverSummary($server);
        $details['limits'] = $server['limits'];

        try {
            $stats = $this->panel->getJson($path . '/resources')['attributes'];
            $details['power_state'] = $stats['current_state'];
            $details['resources'] = $stats['resources'];
        } catch (ToolException $exception) {
            $details['resources_error'] = $exception->getMessage();
        }

        return $this->toJson($details);
    }

    private function powerServer(array $arguments): string
    {
        $action = $this->textArgument($arguments, 'action');
        $body = json_encode(['signal' => $action], JSON_THROW_ON_ERROR);
        $this->panel->post($this->serverPath($arguments) . '/power', [], $body);

        return 'Power action sent: ' . $action;
    }

    private function sendCommand(array $arguments): string
    {
        $command = $this->textArgument($arguments, 'command');
        $body = json_encode(['command' => $command], JSON_THROW_ON_ERROR);
        $this->panel->post($this->serverPath($arguments) . '/command', [], $body);

        return 'Command sent.';
    }

    private function listFiles(array $arguments): string
    {
        $directory = '/';
        if (isset($arguments['directory'])) {
            $directory = $this->textArgument($arguments, 'directory');
        }

        $result = $this->panel->getJson($this->serverPath($arguments) . '/files/list', ['directory' => $directory]);

        $files = [];
        foreach ($result['data'] as $file) {
            $files[] = [
                'name' => $file['attributes']['name'],
                'type' => $file['attributes']['is_file'] ? 'file' : 'directory',
                'size' => $file['attributes']['size'],
                'modified_at' => $file['attributes']['modified_at'],
            ];
        }

        return $this->toJson(['directory' => $directory, 'files' => $files]);
    }

    private function readFile(array $arguments): string
    {
        $file = $this->textArgument($arguments, 'file');
        $response = $this->panel->get($this->serverPath($arguments) . '/files/contents', ['file' => $file]);
        $content = $response->getContent();

        if (strlen($content) > self::MAX_READ_BYTES) {
            throw new ToolException('The file is larger than 256 KB.');
        }

        if (!mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
            throw new ToolException('The file is not a UTF-8 text file.');
        }

        return $content;
    }

    private function writeFile(array $arguments): string
    {
        $path = $this->serverPath($arguments);
        $file = $this->textArgument($arguments, 'file');

        if (!isset($arguments['content']) || !is_string($arguments['content'])) {
            throw new ToolException('The content argument must be text.');
        }

        // The panel only checks file.create when it saves a file.
        $permissions = $this->panel->getJson($path)['meta']['user_permissions'];
        if (!in_array('*', $permissions) && !in_array(Permission::ACTION_FILE_UPDATE, $permissions)) {
            throw new ToolException('This action is unauthorized.');
        }

        $this->panel->post($path . '/files/write', ['file' => $file], $arguments['content'], 'text/plain');

        return 'File saved: ' . $file;
    }

    private function serverPath(array $arguments): string
    {
        $server = $this->textArgument($arguments, 'server');
        if (!preg_match('/^[A-Za-z0-9_-]+$/D', $server)) {
            throw new ToolException('The server argument is not a valid server identifier.');
        }

        return '/servers/' . $server;
    }

    private function textArgument(array $arguments, string $name): string
    {
        $value = $arguments[$name] ?? null;
        if (!is_string($value) || $value === '') {
            throw new ToolException('The ' . $name . ' argument is required and must be text.');
        }

        return $value;
    }

    private function serverSummary(array $server): array
    {
        return [
            'identifier' => $server['identifier'],
            'name' => $server['name'],
            'description' => $server['description'],
            'node' => $server['node'],
            'status' => $server['status'],
            'is_transferring' => $server['is_transferring'],
            'is_node_under_maintenance' => $server['is_node_under_maintenance'],
        ];
    }

    private function toJson(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    private function definitions(): array
    {
        $server = ['type' => 'string', 'description' => 'Server identifier from list_servers'];

        return [
            [
                'name' => 'list_servers',
                'description' => 'List the servers you own or have been given access to.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'page' => ['type' => 'integer', 'minimum' => 1],
                    ],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'get_server',
                'description' => 'Get the status, limits and current resource usage of a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['server' => $server],
                    'required' => ['server'],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'power_server',
                'description' => 'Start, stop, restart or kill a server. Kill can lose unsaved data.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => $server,
                        'action' => ['type' => 'string', 'enum' => ['start', 'stop', 'restart', 'kill']],
                    ],
                    'required' => ['server', 'action'],
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true],
            ],
            [
                'name' => 'send_command',
                'description' => 'Send a command to the console of a running server. The console output is not returned.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => $server,
                        'command' => ['type' => 'string'],
                    ],
                    'required' => ['server', 'command'],
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true],
            ],
            [
                'name' => 'list_files',
                'description' => 'List the files and folders in a directory of a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => $server,
                        'directory' => ['type' => 'string', 'description' => 'Defaults to /'],
                    ],
                    'required' => ['server'],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'read_file',
                'description' => 'Read a text file from a server. Files over 256 KB cannot be read.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => $server,
                        'file' => ['type' => 'string', 'description' => 'Path from the server root, for example /server.properties'],
                    ],
                    'required' => ['server', 'file'],
                ],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'write_file',
                'description' => 'Save a text file on a server. This creates the file or replaces all of its content.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => $server,
                        'file' => ['type' => 'string', 'description' => 'Path from the server root, for example /server.properties'],
                        'content' => ['type' => 'string', 'description' => 'The full new content of the file'],
                    ],
                    'required' => ['server', 'file', 'content'],
                ],
                'annotations' => ['readOnlyHint' => false, 'destructiveHint' => true],
            ],
        ];
    }
}
