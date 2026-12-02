<?php

declare(strict_types=1);

namespace LivingWeb\Connector;

use Illuminate\Database\Eloquent\Model;
use LivingWeb\Connector\Contracts\DocumentMapper;
use LivingWeb\Connector\Exceptions\ConnectorException;
use LivingWeb\Connector\Http\CoreClient;

/**
 * Pushes the application's indexable records to the core, in batches that
 * respect the contract's limits (100 upserts, 500 deletes per request).
 */
final class Syncer
{
    public const UPSERT_BATCH = 100;

    public const DELETE_BATCH = 500;

    /** @param  array<class-string<Model>, class-string<DocumentMapper>>  $mappers */
    public function __construct(
        private readonly CoreClient $client,
        private readonly string $siteId,
        private readonly array $mappers,
    ) {}

    /**
     * Push one record right away (used by the observers).
     *
     * @return array{created: int, updated: int, unchanged: int, deleted: int}
     */
    public function pushModel(Model $model, bool $deleted = false): array
    {
        $mapper = $this->mapperFor($model);
        $externalId = $mapper->externalId($model);
        $document = $deleted ? null : $mapper->toDocument($model);

        $response = $document === null
            ? $this->client->ingest($this->siteId, delete: [$externalId])
            : $this->client->ingest($this->siteId, upsert: [$document]);

        return $response['result'];
    }

    /**
     * Push every indexable record of every mapped model, and remove records
     * the mapper no longer wants indexed.
     *
     * @param  callable(string $message): void|null  $report
     * @return array{created: int, updated: int, unchanged: int, deleted: int}
     */
    public function syncAll(?callable $report = null): array
    {
        $totals = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'deleted' => 0];
        $report ??= static fn (string $m): null => null;

        foreach ($this->mappers as $modelClass => $mapperClass) {
            $mapper = $this->resolve($mapperClass);
            $upserts = [];
            $deletes = [];

            $report("Scanning {$modelClass}");

            foreach ($mapper->query()->lazy() as $model) {
                $document = $mapper->toDocument($model);

                if ($document === null) {
                    $deletes[] = $mapper->externalId($model);
                } else {
                    $document['external_id'] ??= $mapper->externalId($model);
                    $upserts[] = $document;
                }

                if (count($upserts) >= self::UPSERT_BATCH) {
                    $this->add($totals, $this->client->ingest($this->siteId, upsert: $upserts)['result']);
                    $upserts = [];
                }
                if (count($deletes) >= self::DELETE_BATCH) {
                    $this->add($totals, $this->client->ingest($this->siteId, delete: $deletes)['result']);
                    $deletes = [];
                }
            }

            if ($upserts !== [] || $deletes !== []) {
                $this->add($totals, $this->client->ingest($this->siteId, $upserts, $deletes)['result']);
            }
        }

        return $totals;
    }

    public function mapperFor(Model $model): DocumentMapper
    {
        foreach ($this->mappers as $modelClass => $mapperClass) {
            if ($model instanceof $modelClass) {
                return $this->resolve($mapperClass);
            }
        }

        throw ConnectorException::misconfigured('no mapper registered for '.$model::class);
    }

    /** @param  class-string<DocumentMapper>  $class */
    private function resolve(string $class): DocumentMapper
    {
        $mapper = app($class);

        if (! $mapper instanceof DocumentMapper) {
            throw ConnectorException::misconfigured("{$class} must implement DocumentMapper");
        }

        return $mapper;
    }

    /** @param  array{created: int, updated: int, unchanged: int, deleted: int}  $totals */
    private function add(array &$totals, array $result): void
    {
        foreach ($totals as $k => $v) {
            $totals[$k] = $v + (int) ($result[$k] ?? 0);
        }
    }
}
