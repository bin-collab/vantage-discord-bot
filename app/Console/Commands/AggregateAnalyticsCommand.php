<?php

namespace App\Console\Commands;

use App\Services\Analytics\AnalyticsService;
use Illuminate\Console\Command;

class AggregateAnalyticsCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'pcms:aggregate-analytics {--month= : Optional YYYY-MM month to generate monthly report}';

    /**
     * @var string
     */
    protected $description = 'Aggregate daily analytics and generate monthly operational report snapshots';

    public function handle(AnalyticsService $analyticsService): int
    {
        $now = now()->utc();
        $analyticsService->aggregateDay($now->copy()->subDay());
        $analyticsService->aggregateDay($now);

        $monthOption = $this->option('month');
        $month = is_string($monthOption) && preg_match('/^\d{4}-\d{2}$/', $monthOption) === 1
            ? $monthOption
            : $now->format('Y-m');

        $report = $analyticsService->generateMonthlyReport($month);

        $this->info("Aggregated daily metrics and generated monthly report for {$report->report_month} (MAU: {$report->mau}).");

        return self::SUCCESS;
    }
}
