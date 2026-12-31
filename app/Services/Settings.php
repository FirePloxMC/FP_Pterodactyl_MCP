<?php

namespace Pterodactyl\BlueprintFramework\Extensions\fpmcp\Services;

use Pterodactyl\BlueprintFramework\Libraries\ExtensionLibrary\Admin\BlueprintAdminLibrary;

class Settings
{
    public const TABLE = 'fpmcp';

    public const TOOL_DEFAULTS = [
        'list_servers' => true,
        'get_server' => true,
        'power_server' => true,
        'send_command' => true,
        'list_files' => true,
        'read_file' => true,
        'write_file' => false,
    ];

    public function __construct(private BlueprintAdminLibrary $blueprint)
    {
    }

    public function isToolEnabled(string $tool): bool
    {
        if (!array_key_exists($tool, self::TOOL_DEFAULTS)) {
            return false;
        }

        $value = $this->blueprint->dbGet(self::TABLE, $tool);
        if ($value === null) {
            return self::TOOL_DEFAULTS[$tool];
        }

        return $value === '1';
    }

    public function setToolEnabled(string $tool, bool $enabled): void
    {
        $this->blueprint->dbSet(self::TABLE, $tool, $enabled ? '1' : '0');
    }

    public function connectionUrl(): string
    {
        return rtrim(config('app.url'), '/') . '/api/client/extensions/fpmcp';
    }
}
