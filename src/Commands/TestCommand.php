<?php

declare(strict_types=1);

namespace NyonCode\Monitor\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;
use NyonCode\Monitor\Monitor;
use NyonCode\Monitor\QueueWatcher;
use NyonCode\Monitor\ScheduleWatcher;
use NyonCode\Monitor\Sender;
use NyonCode\Monitor\Support\Settings;
use RuntimeException;

/** Shows what is watched and proves that a report really arrives. */
final class TestCommand extends Command
{
    protected $signature = 'nyon-monitor:test {--exception : Also send a test exception}';

    protected $description = 'Verify the monitoring key and list what is being watched';

    public function handle(Monitor $monitor, Sender $sender, Schedule $schedule, ScheduleWatcher $tasks, QueueWatcher $queues): int
    {
        $this->components->twoColumnDetail('Server', Settings::address() ?? 'missing or not https:// (NYON_MONITOR_URL)');
        $this->components->twoColumnDetail('Key', Settings::string('key') === '' ? 'missing (NYON_MONITOR_KEY)' : 'set');

        foreach ([...$tasks->definitions($schedule), ...$queues->definitions()] as $check) {
            $this->components->twoColumnDetail(
                is_string($check['name']) ? $check['name'] : '',
                is_string($check['cron'] ?? null) ? $check['cron'] : 'every 5 minutes',
            );
        }

        if ($this->option('exception')) {
            $monitor->exception(new RuntimeException('Test exception from nyon-monitor:test.'));
        }

        if (! $sender->run($schedule)) {
            $this->components->error((string) $sender->error);

            return self::FAILURE;
        }

        $this->components->info('The server accepted the report.');

        return self::SUCCESS;
    }
}
