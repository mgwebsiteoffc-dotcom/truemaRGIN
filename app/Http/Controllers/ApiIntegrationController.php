<?php

namespace App\Http\Controllers;

use App\Models\Workspace;
use App\Support\ApiPricing;
use App\Support\Competitors\PriceSourceException;
use App\Support\Competitors\PriceSources;
use App\Support\QuickCommerceApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class ApiIntegrationController extends Controller
{
    public function __construct(private PriceSources $sources, private ApiPricing $pricing) {}

    /** Resolve a submitted product/share link at the provider, never by crawling it. */
    public function resolve(Request $request): JsonResponse
    {
        $wid = $this->requireWorkspace($request);
        if ($this->sources->isAdminReview()) {
            return response()->json(['error' => 'Admin review cannot make paid API resolver calls. Ask the brand to purchase access.'], 403);
        }
        if (Workspace::where('id', $wid)->value('plan_status') === 'suspended') {
            return response()->json(['error' => 'Your account is suspended'], 403);
        }
        if (! $this->sources->isLive($wid)) {
            return response()->json(['error' => 'Live API access requires a dashboard plan or an active API purchase'], 403);
        }

        $validator = Validator::make($request->all(), [
            'url' => ['required', 'string', 'max:2048', 'regex:/^https?:\\/\\/[^\\s]+/i'],
        ]);
        if ($validator->fails()) {
            return response()->json(['error' => 'Enter a valid http or https product link'], 422);
        }

        try {
            $client = new QuickCommerceApiClient($this->pricing->apiKey(false));
            $resolution = $client->resolveUrl($validator->validated()['url']);

            return response()->json(['ok' => true, 'resolution' => $resolution]);
        } catch (PriceSourceException $e) {
            return response()->json(['error' => $e->getMessage()], $e->stopAll ? 503 : 400);
        }
    }
}
