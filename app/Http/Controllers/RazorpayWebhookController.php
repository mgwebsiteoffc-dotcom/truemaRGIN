<?php

namespace App\Http\Controllers;

use App\Models\ApiSubscription;
use App\Models\ApiWebhookEvent;
use App\Support\ApiSubscriptionManager;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class RazorpayWebhookController extends Controller
{
    public function __construct(private ApiSubscriptionManager $subscriptions) {}

    public function handle(Request $request): JsonResponse
    {
        $secret = (string) config('services.razorpay.webhook_secret');
        if ($secret === '') {
            return response()->json(['error' => 'Razorpay webhooks are not configured'], 503);
        }
        $raw = $request->getContent();
        $signature = (string) $request->header('X-Razorpay-Signature', '');
        $expected = hash_hmac('sha256', $raw, $secret);
        if ($signature === '' || ! hash_equals($expected, $signature)) {
            return response()->json(['error' => 'Invalid webhook signature'], 401);
        }
        $data = json_decode($raw, true);
        if (! is_array($data) || empty($data['event'])) {
            return response()->json(['error' => 'Invalid webhook payload'], 400);
        }

        $eventType = (string) $data['event'];
        $eventId = (string) ($data['id'] ?? $data['event_id'] ?? hash('sha256', $raw));
        $entity = $this->subscriptionEntity($data);
        $payment = $data['payload']['payment']['entity'] ?? $data['payload']['payment'] ?? [];
        $subscriptionId = (string) ($entity['id'] ?? '');
        $notes = (array) ($entity['notes'] ?? []);
        $purchaseId = (string) ($notes['api_purchase_id'] ?? '');
        $local = $subscriptionId !== ''
            ? ApiSubscription::where('razorpay_subscription_id', $subscriptionId)->first()
            : ($purchaseId !== '' ? ApiSubscription::where('api_purchase_id', $purchaseId)->first() : null);
        if (! $local) {
            // Do not create a customer subscription from an unrecognised webhook.
            return response()->json(['ok' => true, 'ignored' => true], 202);
        }
        if (ApiWebhookEvent::where('event_id', $eventId)->exists()) {
            return response()->json(['ok' => true, 'event' => $eventType, 'duplicate' => true]);
        }

        $eventAt = isset($data['created_at']) && is_numeric($data['created_at'])
            ? Carbon::createFromTimestamp((int) $data['created_at']) : now();
        $paymentId = (string) ($payment['id'] ?? $entity['payment_id'] ?? '');
        $duplicate = false;

        try {
            DB::transaction(function () use ($eventId, $eventType, $local, $eventAt, $entity, $paymentId, &$duplicate) {
                $event = ApiWebhookEvent::firstOrCreate(['event_id' => $eventId], [
                    'api_subscription_id' => $local->id,
                    'event_type' => $eventType,
                    'provider_event_at' => $eventAt,
                ]);
                if (! $event->wasRecentlyCreated) {
                    $duplicate = true;

                    return;
                }
                $this->subscriptions->sync($local, $entity, $eventType, $paymentId ?: null, $eventAt);
            });
        } catch (Throwable $e) {
            report($e);

            return response()->json(['error' => 'Webhook could not be processed'], 500);
        }

        return response()->json(['ok' => true, 'event' => $eventType, 'duplicate' => $duplicate]);
    }

    private function subscriptionEntity(array $data): array
    {
        $subscription = $data['payload']['subscription']['entity']
            ?? $data['payload']['subscription']
            ?? $data['subscription']['entity']
            ?? $data['subscription']
            ?? [];

        return is_array($subscription) ? $subscription : [];
    }
}
