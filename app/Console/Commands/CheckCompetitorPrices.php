<?php

namespace App\Console\Commands;

use App\Models\CompetitorWatch;
use App\Models\Workspace;
use App\Support\Competitors\PriceSourceException;
use App\Support\Competitors\PriceSources;
use App\Support\Competitors\PriceTracker;
use Illuminate\Console\Command;
use Illuminate\Support\Sleep;
use Throwable;

class CheckCompetitorPrices extends Command
{
    protected $signature = 'competitors:check {--workspace= : Check one workspace id only} {--force : Check now, even if not due yet}';

    protected $description = 'Check competitor prices for every watch that is due';

    /** Stop well before the next hourly run. Whatever is left is picked up then. */
    private const MAX_MINUTES = 40;

    /** After this many failures in a row, leave that platform alone until the next run. */
    private const MAX_FAILURES = 3;

    public function handle(PriceTracker $tracker, PriceSources $sources): int
    {
        $stopAt = now()->addMinutes(self::MAX_MINUTES);
        $only = (string) $this->option('workspace');
        $done = 0;
        $failures = [];

        $watches = CompetitorWatch::query()
            ->whereNotIn('workspace_id', Workspace::where('plan_status', 'suspended')->pluck('id'))
            ->when($only !== '', fn ($q) => $q->where('workspace_id', $only))
            ->get();

        foreach ($watches as $watch) {
            foreach ($tracker->pairs($watch) as [$platform, $place]) {
                if (($failures[$platform] ?? 0) >= self::MAX_FAILURES) {
                    continue;
                }
                if (! $this->option('force') && ! $tracker->isDue($watch, $platform, $place)) {
                    continue;
                }
                if (! $tracker->withinLimit($watch->workspace_id, $watch->kind)) {
                    $this->line("{$watch->title} | skipped, monthly checks are used up");
                    break;
                }
                if (now()->gte($stopAt)) {
                    break 2;
                }

                try {
                    $result = $tracker->check($watch, $platform, $place);
                    $failures[$platform] = 0;
                    $done++;
                    $this->line("{$watch->title} | {$platform} | {$place['label']} | {$result['items']} products, {$result['cuts']} price cuts");
                } catch (PriceSourceException $e) {
                    $failures[$platform] = ($failures[$platform] ?? 0) + 1;
                    $this->warn("{$watch->title} | {$platform} | {$place['label']} | {$e->getMessage()}");
                    if ($e->stopAll) {
                        $this->error('Stopped. See storage/logs/laravel.log for the reason.');

                        return self::FAILURE;
                    }
                } catch (Throwable $e) {
                    // A fault in one watch must not stop the others.
                    report($e);
                    $failures[$platform] = ($failures[$platform] ?? 0) + 1;
                    $this->error("{$watch->title} | {$platform} | {$place['label']} | {$e->getMessage()}");
                }

                // Stay well under the provider's limit of 100 calls a minute.
                if ($sources->isLive($watch->workspace_id)) {
                    Sleep::for(700)->milliseconds();
                }
            }
        }

        $this->info("Competitor check finished. {$done} check(s) done.");

        return self::SUCCESS;
    }
}
