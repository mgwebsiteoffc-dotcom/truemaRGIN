<?php

namespace App\Console\Commands;

use App\Models\DigestLog;
use App\Models\DigestSubscription;
use App\Models\Workspace;
use App\Support\TrueMargin;
use Illuminate\Console\Command;

class SendScheduledDigest extends Command
{
    protected $signature = 'digest:send {--workspace= : Send to one workspace id only} {--force : Send regardless of the chosen day}';

    protected $description = 'Send the weekly business summary to every brand that has it switched on';

    public function handle(): int
    {
        $today = now()->format('l');          // Monday, Tuesday, ...
        $only = (string) $this->option('workspace');
        $force = (bool) $this->option('force');

        $query = DigestSubscription::query()
            ->where(function ($q) {
                $q->where('email_enabled', 1)
                    ->orWhere('slack_enabled', 1)
                    ->orWhere('whatsapp_enabled', 1);
            });

        if ($only !== '') {
            $query->where('workspace_id', $only);
        }

        $subs = $query->get();
        $sent = 0;
        $skipped = 0;

        foreach ($subs as $sub) {
            // Respect the day the owner picked, e.g. "Monday 8 AM".
            if (!$force && $only === '' && $sub->send_day) {
                $day = trim(explode(' ', $sub->send_day)[0]);
                if ($day !== '' && strtolower($day) !== strtolower($today)) {
                    $skipped++;
                    continue;
                }
            }

            $workspace = Workspace::find($sub->workspace_id);
            $brand = $workspace?->brand_name ?? 'Your brand';
            $text = TrueMargin::buildDigestText($sub->workspace_id);
            $plan = TrueMargin::getPlan($sub->workspace_id);

            $channels = [];
            if ($sub->email_enabled && $sub->email_to) {
                $channels['email'] = $sub->email_to;
            }
            if ($sub->slack_enabled && TrueMargin::PLANS[$plan]['slack']) {
                $channels['slack'] = $sub->slack_webhook;
            }
            if ($sub->whatsapp_enabled && TrueMargin::PLANS[$plan]['whatsapp'] && $sub->whatsapp_to) {
                $channels['whatsapp'] = $sub->whatsapp_to;
            }

            if (!$channels) {
                $skipped++;
                continue;
            }

            foreach ($channels as $channel => $destination) {
                [$status, $note] = TrueMargin::sendDigestChannel($channel, $destination, $text);
                TrueMargin::logDigest($sub->workspace_id, $channel, $destination, $status, $text);

                $this->line(sprintf('%s | %s | %s | %s', $brand, $channel, $status, $note));
            }

            $sent++;
        }

        $this->info("Digest run finished. Sent to {$sent} brand(s), skipped {$skipped}.");

        return self::SUCCESS;
    }
}
