<?php

namespace App\Console\Commands;

use App\Services\Discord\DiscordBotClient;
use Illuminate\Console\Command;

class DiscordSyncCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'discord:sync {--guild= : Optional Discord Guild ID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Trigger an immediate structure and member sync from the Discord Bot';

    public function handle(DiscordBotClient $botClient): int
    {
        $guildOption = $this->option('guild');
        $guildId = is_string($guildOption) && $guildOption !== '' ? $guildOption : null;

        $result = $botClient->triggerSync($guildId);

        $this->info('Discord sync triggered: '.json_encode($result, JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
