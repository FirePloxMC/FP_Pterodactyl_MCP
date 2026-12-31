<?php

namespace Pterodactyl\BlueprintFramework\Extensions\fpmcp\Services;

class ProtocolException extends \Exception
{
    public function __construct(
        int $code,
        string $message,
        public int $httpStatus = 400,
        public array $data = [],
    ) {
        parent::__construct($message, $code);
    }
}
