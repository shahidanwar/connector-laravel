<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Exceptions;

use Illuminate\Http\Client\Response;
use RuntimeException;

class ConnectorException extends RuntimeException
{
    /** @var array<string, mixed> */
    public array $details = [];

    public static function fromResponse(Response $response): self
    {
        $json = $response->json() ?? [];
        $reason = $json['reason'] ?? $json['message'] ?? $response->body();

        $e = new self(sprintf('LivingWeb core answered %d: %s', $response->status(), is_string($reason) ? $reason : json_encode($reason)), $response->status());
        $e->details = is_array($json) ? $json : [];

        return $e;
    }

    public static function misconfigured(string $what): self
    {
        return new self("LivingWeb connector is not configured: {$what}. See config/livingweb.php.");
    }
}
