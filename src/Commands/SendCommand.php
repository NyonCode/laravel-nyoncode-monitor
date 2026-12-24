<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use NyonCode\Monitor\Sender;

/** The scheduler sends by itself; this is for servers that do not run it. */
final class SendCommand extends Command
{
    protected $signature = 'nyon-monitor:send';

    protected $description = 'Send the waiting monitoring records to NyonCode';

    public function handle(Sender $sender, Schedule $schedule): int
    {
        if ($sender->run($schedule)) {
            $this->components->info('Everything has been delivered.');

            return self::SUCCESS;
        }

        $this->components->error((string) $sender->error);

        return self::FAILURE;
    }
}
