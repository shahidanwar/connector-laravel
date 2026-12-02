<?php

declare(strict_types=1);

namespace LivingWeb\Connector\Console;

use Illuminate\Console\Command;
use LivingWeb\Connector\Exceptions\ConnectorException;
use LivingWeb\Connector\Http\CoreClient;

/**
 * php artisan livingweb:tools:register
 *
 * Sends the tool definitions from config('livingweb.tools') to the core,
 * replacing the ones this connector key registered before. Run it on
 * deploy, next to livingweb:sync.
 */
class RegisterToolsCommand extends Command
{
    protected $signature = 'livingweb:tools:register {--list : Show the tools the core has, without changing anything}';

    protected $description = 'Register this application\'s LivingWeb tools with the core';

    public function handle(CoreClient $client): int
    {
        try {
            if ($this->option('list')) {
                foreach ($client->tools()['tools'] as $tool) {
                    $this->line(sprintf('%-24s %s %s', $tool['name'], $tool['enabled'] ? 'on ' : 'off', $tool['endpoint']));
                }

                return self::SUCCESS;
            }

            $tools = config('livingweb.tools', []);
            if (! is_array($tools)) {
                $this->error('config livingweb.tools must be a list of tool definitions');

                return self::FAILURE;
            }
            foreach ($tools as &$tool) {
                if (isset($tool['endpoint']) && ! str_starts_with((string) $tool['endpoint'], 'http')) {
                    $tool['endpoint'] = url((string) $tool['endpoint']);
                }
            }
            unset($tool);

            $result = $client->registerTools($tools);
            $this->info(sprintf('Registered %d tool(s), removed %d.', count($result['tools']), $result['removed']));
            foreach ($result['tools'] as $tool) {
                $this->line('  '.$tool['name'].'  →  '.$tool['endpoint']);
            }

            return self::SUCCESS;
        } catch (ConnectorException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
