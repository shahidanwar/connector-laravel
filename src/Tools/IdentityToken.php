<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Tools;

use InvalidArgumentException;

/**
 * Mints identity tokens for signed-in users
 * (packages/connector-contract/schema/identity.md). Signed with the
 * connector secret, so only this application can vouch for who a visitor
 * is; the widget merely carries the token to the core.
 */
final class IdentityToken
{
    public const MAX_LIFETIME = 86400;

    public function __construct(
        private readonly string $keyId,
        private readonly string $secret,
    ) {}

    /**
     * @param  array{email?: string|null, name?: string|null, site?: string|null, claims?: array<string, scalar>, ttl?: int}  $options
     */
    public function mint(string $subject, array $options = [], ?int $now = null): string
    {
        if (preg_match('/^[A-Za-z0-9._:@-]{1,128}$/', $subject) !== 1) {
            throw new InvalidArgumentException('identity subject must match ^[A-Za-z0-9._:@-]{1,128}$');
        }
        $now ??= time();
        $ttl = min(self::MAX_LIFETIME, max(60, (int) ($options['ttl'] ?? 3600)));

        $payload = ['sub' => $subject, 'iat' => $now, 'exp' => $now + $ttl];
        foreach (['email', 'name', 'site'] as $claim) {
            if (! empty($options[$claim])) {
                $payload[$claim] = mb_substr((string) $options[$claim], 0, 190);
            }
        }
        if (! empty($options['claims'])) {
            $payload['claims'] = (object) array_slice(array_filter($options['claims'], fn ($v) => is_scalar($v) || $v === null), 0, 10, true);
        }

        $header = self::b64(json_encode(['alg' => 'HS256', 'typ' => 'LW-ID', 'kid' => $this->keyId], JSON_THROW_ON_ERROR));
        $body = self::b64(json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        return $header.'.'.$body.'.'.self::b64(hash_hmac('sha256', $header.'.'.$body, $this->secret, true));
    }

    private static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
