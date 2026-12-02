<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Tools;

use Illuminate\Http\JsonResponse;

/**
 * Builds the response a tool endpoint returns
 * (packages/connector-contract/schema/tools.md section 4), within its
 * limits: a plain-text summary up to 1,000 characters, up to 20 flat
 * scalar facts, up to 5 links.
 */
final class ToolResult
{
    /**
     * @param  array<string, scalar|null>  $data
     * @param  array<int, array{title: string, url: string}>  $links
     */
    public static function ok(string $summary, array $data = [], array $links = []): JsonResponse
    {
        $facts = [];
        foreach (array_slice($data, 0, 20, true) as $key => $value) {
            if ((is_scalar($value) || $value === null) && preg_match('/^[A-Za-z0-9_.-]{1,40}$/', (string) $key) === 1) {
                $facts[$key] = is_string($value) ? mb_substr(strip_tags($value), 0, 1000) : $value;
            }
        }

        return new JsonResponse([
            'ok' => true,
            'summary' => mb_substr(trim(strip_tags($summary)), 0, 1000),
            'data' => (object) $facts,
            'links' => array_values(array_map(fn (array $l) => ['title' => mb_substr(strip_tags($l['title']), 0, 120), 'url' => $l['url']], array_slice($links, 0, 5))),
        ]);
    }

    /** @param  'not_found'|'forbidden'|'invalid_arguments'|'unavailable'|'rejected'  $error */
    public static function error(string $error, string $message, ?int $status = null): JsonResponse
    {
        $status ??= match ($error) {
            'not_found' => 404,
            'forbidden' => 403,
            'invalid_arguments' => 422,
            'rejected' => 400,
            default => 503,
        };

        return new JsonResponse(['ok' => false, 'error' => $error, 'message' => mb_substr(strip_tags($message), 0, 500)], $status);
    }
}
