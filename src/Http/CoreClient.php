<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Http;

use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use LivingWeb\Connector\Exceptions\ConnectorException;

/**
 * Signed HTTP client for the core's connector endpoints.
 */
final class CoreClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly RequestSigner $signer,
        private readonly string $baseUrl,
        private readonly int $timeout = 15,
    ) {}

    /** @return array<string, mixed> */
    public function ping(): array
    {
        return $this->request('GET', '/v1/connector/ping');
    }

    /**
     * @param  array<int, array<string, mixed>>  $upsert
     * @param  array<int, string>  $delete
     * @return array{site: array<string, mixed>, result: array{created: int, updated: int, unchanged: int, deleted: int}}
     */
    public function ingest(string $siteId, array $upsert = [], array $delete = []): array
    {
        $body = [];
        if ($upsert !== []) {
            $body['upsert'] = array_values($upsert);
        }
        if ($delete !== []) {
            $body['delete'] = array_values($delete);
        }

        return $this->request('POST', "/v1/sites/{$siteId}/documents", $body);
    }

    /**
     * Register this application's tools, replacing the ones this key
     * registered before (tools.md section 1).
     *
     * @param  array<int, array<string, mixed>>  $tools
     * @return array{tools: array<int, array<string, mixed>>, removed: int}
     */
    public function registerTools(array $tools): array
    {
        return $this->request('PUT', '/v1/tools', ['tools' => array_values($tools)]);
    }

    /** @return array{tools: array<int, array<string, mixed>>} */
    public function tools(): array
    {
        return $this->request('GET', '/v1/tools');
    }

    /** @return array<string, mixed> */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $json = $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        $pending = $this->http
            ->baseUrl($this->baseUrl)
            ->timeout($this->timeout)
            ->acceptJson()
            ->withHeaders($this->signer->headers($method, $path, $json));

        if ($body !== null) {
            $pending = $pending->withBody($json, 'application/json');
        }

        try {
            /** @var Response $response */
            $response = $pending->send($method, $path)->throw();
        } catch (RequestException $e) {
            throw ConnectorException::fromResponse($e->response);
        }

        return $response->json() ?? [];
    }
}
