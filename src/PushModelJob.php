<?php

declare(strict_types=1);

namespace LivingWeb\Connector;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

final class PushModelJob implements ShouldQueue
{
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @param  class-string<Model>  $modelClass */
    public function __construct(
        public readonly string $modelClass,
        public readonly string $key,
        public readonly bool $deleted,
        /** @var array<string, mixed>|null */
        public readonly ?array $attributes,
    ) {}

    public function handle(Syncer $syncer): void
    {
        $model = $this->deleted
            ? (new $this->modelClass)->forceFill([(new $this->modelClass)->getKeyName() => $this->key])
            : ($this->modelClass)::query()->find($this->key);

        if ($model === null) {
            // Deleted between save and push: treat as a delete.
            $model = (new $this->modelClass)->forceFill([(new $this->modelClass)->getKeyName() => $this->key]);
            $syncer->pushModel($model, true);

            return;
        }

        $syncer->pushModel($model, $this->deleted);
    }
}
