<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Request;
use LivingWeb\Connector\Http\RequestSigner;
use LivingWeb\Connector\Tools\ToolCall;
use LivingWeb\Connector\Tools\ToolResult;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects tool endpoints: the request must carry a valid signature from
 * the Servidge core, made with this application's connector key
 * (signing.md), within the clock skew, with a nonce not seen before.
 * On success the parsed call is available as $request->attributes->get('servidge.call') (also under 'livingweb.call').
 *
 *   Route::post('servidge/tools/order_lookup', OrderLookup::class)->middleware('servidge.tools');
 */
class VerifyToolRequest
{
    public const MAX_SKEW_SECONDS = 300;

    public function __construct(
        private readonly RequestSigner $signer,
        private readonly Cache $cache,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $keyId = (string) $request->header('X-LivingWeb-Key-Id', '');
        $timestamp = (string) $request->header('X-LivingWeb-Timestamp', '');
        $nonce = (string) $request->header('X-LivingWeb-Nonce', '');
        $signature = strtolower((string) $request->header('X-LivingWeb-Signature', ''));

        if ($keyId === '' || $keyId !== $this->signer->keyId() || ! ctype_digit($timestamp) || preg_match('/^[A-Za-z0-9]{16,64}$/', $nonce) !== 1 || $signature === '') {
            return ToolResult::error('rejected', 'missing or unknown signature headers', 401);
        }
        if (abs(time() - (int) $timestamp) > self::MAX_SKEW_SECONDS) {
            return ToolResult::error('rejected', 'request timestamp outside the allowed skew', 401);
        }

        $expected = $this->signer->sign($request->getMethod(), $request->path(), $request->getContent(), (int) $timestamp, $nonce);
        if (! hash_equals($expected, $signature)) {
            return ToolResult::error('rejected', 'bad signature', 401);
        }
        if (! $this->cache->add('livingweb:tool-nonce:'.$nonce, 1, self::MAX_SKEW_SECONDS)) {
            return ToolResult::error('rejected', 'replayed request', 401);
        }

        $body = json_decode($request->getContent(), true);
        if (! is_array($body) || ! is_string($body['call_id'] ?? null)) {
            return ToolResult::error('invalid_arguments', 'body is not a tool call');
        }

        $call = ToolCall::fromArray($body);
        $request->attributes->set('servidge.call', $call);
        $request->attributes->set('livingweb.call', $call);

        return $next($request);
    }
}
