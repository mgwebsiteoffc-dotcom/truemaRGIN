<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Support\ApiPricing;
use App\Support\Competitors\PriceSourceException;
use App\Support\QuickCommerceApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SiteController extends Controller
{
    public function __construct(private ApiPricing $pricing) {}

    public function index(): JsonResponse
    {
        return response()->json($this->pricing->publicPayload());
    }

    public function contact(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:100',
            'email' => 'required|email|max:190',
            'message' => 'required|string|min:10|max:5000',
        ]);

        ContactMessage::create([
            'id' => (string) Str::uuid(),
            'name' => trim($data['name']),
            'email' => strtolower(trim($data['email'])),
            'message' => trim($data['message']),
            'status' => 'new',
        ]);

        return response()->json([
            'ok' => true,
            'message' => 'Thanks. Your message has been sent to the TrueMargin team.',
        ], 201);
    }

    /** Free provider metadata; no API key or customer data is exposed. */
    public function platforms(): JsonResponse
    {
        try {
            $data = (new QuickCommerceApiClient($this->pricing->apiKey(false)))->supportedPlatforms();

            return response()->json([
                'platforms' => $data['platforms'] ?? [],
                'groups' => $data['groups'] ?? [],
                'countries' => $data['countries'] ?? [],
            ]);
        } catch (PriceSourceException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }
    }
}
