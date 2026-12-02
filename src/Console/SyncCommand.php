<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Console;

use Illuminate\Console\Command;
use LivingWeb\Connector\Exceptions\ConnectorException;
use LivingWeb\Connector\Http\CoreClient;
use LivingWeb\Connector\Syncer;

class SyncCommand extends Command
{
    protected $signature = 'servidge:sync {--check : Only verify the connection and show the site}';

    /** @var array<int, string> */
    protected $aliases = ['livingweb:sync'];

    protected $description = 'Push every indexable record to the Servidge core and reconcile removals';

    public function handle(CoreClient $client, Syncer $syncer): int
    {
        try {
            $ping = $client->ping();
        } catch (ConnectorException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf('Connected as "%s" (account %s, plan %s).', $ping['key']['name'], $ping['account']['name'], $ping['account']['plan']));

        $siteId = (string) config('servidge.site_id');
        $site = collect($ping['sites'])->firstWhere('id', $siteId);

        if ($site === null) {
            $this->error("Site {$siteId} is not reachable with this key. Sites available: ".collect($ping['sites'])->pluck('id')->join(', '));

            return self::FAILURE;
        }

        $this->line("Site: {$site['name']} ({$site['url']}), {$site['indexed_documents_count']} documents indexed.");

        if ($this->option('check')) {
            return self::SUCCESS;
        }

        if (config('servidge.indexable', []) === []) {
            $this->warn('No indexable models configured (config/servidge.php, "indexable"). Nothing to sync.');

            return self::SUCCESS;
        }

        $totals = $syncer->syncAll(fn (string $m) => $this->line($m));

        $this->info(sprintf(
            'Done: %d created, %d updated, %d unchanged, %d deleted.',
            $totals['created'], $totals['updated'], $totals['unchanged'], $totals['deleted'],
        ));

        return self::SUCCESS;
    }
}
