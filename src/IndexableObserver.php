<?php

declare(strict_types=1);

namespace LivingWeb\Connector;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pushes a record to the core when it is saved or deleted. Failures are
 * logged, never thrown: the application's own save must not fail because
 * the index is unreachable. The scheduled sync reconciles anything missed.
 */
final class IndexableObserver
{
    public function __construct(private readonly Syncer $syncer) {}

    public function saved(Model $model): void
    {
        $this->push($model, false);
    }

    public function deleted(Model $model): void
    {
        $this->push($model, true);
    }

    private function push(Model $model, bool $deleted): void
    {
        $job = new PushModelJob($model::class, (string) $model->getKey(), $deleted, $deleted ? null : $model->getAttributes());
        $queue = config('livingweb.queue');

        try {
            if ($queue === null || $queue === '') {
                $job->handle($this->syncer);
            } else {
                dispatch($job)->onConnection($queue);
            }
        } catch (Throwable $e) {
            Log::warning('LivingWeb: failed to push '.$model::class.'#'.$model->getKey(), ['error' => $e->getMessage()]);
        }
    }
}
