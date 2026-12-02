<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Tools;

/**
 * The verified body of a tool call (tools.md section 2), as the controller
 * receives it from VerifyToolRequest.
 */
final class ToolCall
{
    /**
     * @param  array<string, scalar>  $arguments
     * @param  array{subject: string, email: string|null, name: string|null, claims: array<string, scalar>}|null  $identity
     * @param  array{session_id: string, locale: string|null, page_url: string|null}  $visitor
     */
    public function __construct(
        public readonly string $tool,
        public readonly string $callId,
        public readonly array $arguments,
        public readonly ?array $identity,
        public readonly array $visitor,
        public readonly string $conversationId,
        public readonly ?string $confirmedAt,
    ) {}

    /** @param  array<string, mixed>  $body */
    public static function fromArray(array $body): self
    {
        $identity = is_array($body['identity'] ?? null) && is_string($body['identity']['subject'] ?? null) ? [
            'subject' => $body['identity']['subject'],
            'email' => is_string($body['identity']['email'] ?? null) ? $body['identity']['email'] : null,
            'name' => is_string($body['identity']['name'] ?? null) ? $body['identity']['name'] : null,
            'claims' => is_array($body['identity']['claims'] ?? null) ? $body['identity']['claims'] : [],
        ] : null;

        return new self(
            (string) ($body['tool'] ?? ''),
            (string) ($body['call_id'] ?? ''),
            is_array($body['arguments'] ?? null) ? $body['arguments'] : [],
            $identity,
            [
                'session_id' => (string) ($body['visitor']['session_id'] ?? ''),
                'locale' => $body['visitor']['locale'] ?? null,
                'page_url' => $body['visitor']['page_url'] ?? null,
            ],
            (string) ($body['conversation_id'] ?? ''),
            is_string($body['confirmed_at'] ?? null) ? $body['confirmed_at'] : null,
        );
    }

    public function subject(): ?string
    {
        return $this->identity['subject'] ?? null;
    }

    public function argument(string $name, mixed $default = null): mixed
    {
        return $this->arguments[$name] ?? $default;
    }

    /** True when the visitor confirmed this call (required before doing anything that changes state). */
    public function isConfirmed(): bool
    {
        return $this->confirmedAt !== null;
    }
}
