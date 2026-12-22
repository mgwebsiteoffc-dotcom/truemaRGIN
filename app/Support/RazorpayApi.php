<?php

namespace App\Support;

use App\Models\ApiPlan;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Server-side Razorpay calls for API packs and recurring monthly subscriptions. */
class RazorpayApi
{
    public function createOrder(int $amountPaise, string $receipt, array $notes): array
    {
        return $this->send('POST', '/v1/orders', [
            'amount' => $amountPaise,
            'currency' => 'INR',
            'receipt' => $receipt,
            'notes' => $notes,
        ]);
    }

    public function createPlan(ApiPlan $plan, int $amountPaise): array
    {
        return $this->send('POST', '/v1/plans', [
            'period' => 'monthly',
            'interval' => 1,
            'item' => [
                'name' => $plan->name,
                'amount' => $amountPaise,
                'currency' => 'INR',
                'description' => $plan->credits.' API credits per month',
            ],
            'notes' => ['api_plan_id' => $plan->id],
        ]);
    }

    public function createSubscription(string $planId, string $workspaceId, string $purchaseId): array
    {
        return $this->send('POST', '/v1/subscriptions', [
            'plan_id' => $planId,
            // Razorpay requires a bounded subscription. 120 monthly cycles is
            // ten years; the customer or an administrator can cancel earlier.
            'total_count' => 120,
            'quantity' => 1,
            'customer_notify' => true,
            'notes' => [
                'workspace_id' => $workspaceId,
                'api_purchase_id' => $purchaseId,
            ],
        ]);
    }

    public function subscription(string $id): array
    {
        return $this->send('GET', '/v1/subscriptions/'.rawurlencode($id));
    }

    public function cancelSubscription(string $id): array
    {
        return $this->send('POST', '/v1/subscriptions/'.rawurlencode($id).'/cancel', []);
    }

    public function payment(string $id): array
    {
        return $this->send('GET', '/v1/payments/'.rawurlencode($id));
    }

    private function send(string $method, string $path, array $body = []): array
    {
        $request = Http::withBasicAuth(
            (string) config('services.razorpay.key_id'),
            (string) config('services.razorpay.key_secret'),
        )->acceptJson()->connectTimeout(10)->timeout(20);

        try {
            $response = $method === 'GET'
                ? $request->get('https://api.razorpay.com'.$path)
                : $request->post('https://api.razorpay.com'.$path, $body);
        } catch (\Throwable) {
            throw new RuntimeException('Razorpay could not be reached. Please try again.');
        }

        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('Razorpay could not complete the request. Please try again.');
        }

        return $response->json();
    }
}
