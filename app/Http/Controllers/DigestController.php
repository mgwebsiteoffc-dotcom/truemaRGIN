<?php

namespace App\Http\Controllers;

use App\Models\DigestLog;
use App\Models\DigestSubscription;
use App\Support\TrueMargin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DigestController extends Controller
{
    private function wid(Request $request): string
    {
        return $this->requireWorkspace($request);
    }

    public function settings(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $sub = TrueMargin::digestSub($wid);
        $plan = TrueMargin::getPlan($wid);

        return response()->json(array_merge(
            $sub ? $sub->toArray() : ['workspace_id' => $wid],
            [
                'plan' => $plan,
                'whatsapp_allowed' => TrueMargin::PLANS[$plan]['whatsapp'],
                'slack_allowed' => TrueMargin::PLANS[$plan]['slack'],
            ]
        ));
    }

    public function saveSettings(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $plan = TrueMargin::getPlan($wid);

        $emailEnabled = $request->boolean('email_enabled') ? 1 : 0;
        $slackEnabled = $request->boolean('slack_enabled') ? 1 : 0;
        $whatsappEnabled = $request->boolean('whatsapp_enabled') ? 1 : 0;

        if ($whatsappEnabled && !TrueMargin::PLANS[$plan]['whatsapp']) {
            return response()->json(['error' => 'WhatsApp summary is available on Scale plan. Please upgrade.'], 403);
        }
        if ($slackEnabled && !TrueMargin::PLANS[$plan]['slack']) {
            return response()->json(['error' => 'Slack summary is available on Pro and Scale plans. Please upgrade.'], 403);
        }

        DigestSubscription::updateOrCreate(
            ['workspace_id' => $wid],
            [
                'email_enabled' => $emailEnabled,
                'email_to' => (string) $request->input('email_to', ''),
                'slack_enabled' => $slackEnabled,
                'slack_webhook' => (string) $request->input('slack_webhook', ''),
                'whatsapp_enabled' => $whatsappEnabled,
                'whatsapp_to' => (string) $request->input('whatsapp_to', ''),
                'send_day' => (string) $request->input('send_day', 'Monday 8 AM'),
            ]
        );

        return response()->json(['ok' => true, 'message' => 'Digest settings saved.']);
    }

    public function send(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $plan = TrueMargin::getPlan($wid);
        $channel = (string) $request->input('channel', 'email');

        if ($channel === 'whatsapp' && !TrueMargin::PLANS[$plan]['whatsapp']) {
            return response()->json(['error' => 'WhatsApp summary is available on Scale plan. Please upgrade.'], 403);
        }
        if ($channel === 'slack' && !TrueMargin::PLANS[$plan]['slack']) {
            return response()->json(['error' => 'Slack summary is available on Pro and Scale plans. Please upgrade.'], 403);
        }

        $sub = TrueMargin::digestSub($wid);
        $dest = match ($channel) {
            'email' => $sub?->email_to ?? '',
            'slack' => $sub?->slack_webhook ?? '',
            'whatsapp' => $sub?->whatsapp_to ?? '',
            default => '',
        };

        $text = TrueMargin::buildDigestText($wid);
        [$status, $note] = TrueMargin::sendDigestChannel($channel, $dest, $text);
        TrueMargin::logDigest($wid, $channel, $dest, $status, $text);

        return response()->json([
            'ok' => in_array($status, ['sent', 'demo'], true),
            'status' => $status,
            'note' => $note,
            'preview' => mb_substr($text, 0, 800),
        ]);
    }

    public function logs(Request $request): JsonResponse
    {
        $wid = $this->wid($request);

        return response()->json([
            'data' => DigestLog::where('workspace_id', $wid)->orderBy('created_at', 'desc')->limit(20)->get(),
        ]);
    }
}
