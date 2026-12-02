<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Turns one of the application's models into a connector document
 * (packages/connector-contract/schema/document.schema.json).
 *
 * Only public content may be returned. If a record should not be indexed
 * (draft, unpublished, private), return null from toDocument() and it is
 * removed from the index instead.
 */
interface DocumentMapper
{
    /** The query that yields every record this mapper may index. */
    public function query(): Builder;

    /** Stable id on this platform, e.g. "page:{$model->id}". */
    public function externalId(Model $model): string;

    /**
     * @return array<string, mixed>|null the document, or null if the record must not be indexed
     */
    public function toDocument(Model $model): ?array;
}
