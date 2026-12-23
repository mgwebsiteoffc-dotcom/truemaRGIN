<?php

namespace App\Http\Controllers;

use App\Models\SiteContent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SiteContentController extends Controller
{
    /** Public, plain-text copy only; no HTML or administrator data is exposed. */
    public function show(): JsonResponse
    {
        return response()->json(['content' => SiteContent::values()]);
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'content' => SiteContent::values(),
            'defaults' => SiteContent::DEFAULTS,
            'labels' => SiteContent::LABELS,
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'content' => ['required', 'array', 'min:1'],
            'content.*' => ['present', 'string', 'max:5000'],
        ]);

        $provided = $data['content'];
        $unknown = array_diff(array_keys($provided), array_keys(SiteContent::DEFAULTS));
        if ($unknown !== []) {
            return response()->json(['error' => 'Unknown content key: '.$unknown[0]], 422);
        }

        // Save only known keys. Omitted fields keep their existing values.
        $provided = array_intersect_key($provided, SiteContent::DEFAULTS);
        $adminId = (string) $request->attributes->get('uid');
        DB::transaction(function () use ($provided, $adminId) {
            foreach ($provided as $key => $value) {
                SiteContent::updateOrCreate(
                    ['key' => $key],
                    ['value' => $value, 'updated_by' => $adminId]
                );
            }
        });

        return response()->json([
            'ok' => true,
            'message' => 'Public website content updated.',
            'content' => SiteContent::values(),
        ]);
    }

    public function reset(Request $request): JsonResponse
    {
        $key = (string) $request->route('key');
        if (! array_key_exists($key, SiteContent::DEFAULTS)) {
            return response()->json(['error' => 'Unknown content key'], 404);
        }

        SiteContent::updateOrCreate(
            ['key' => $key],
            ['value' => SiteContent::DEFAULTS[$key], 'updated_by' => (string) $request->attributes->get('uid')]
        );

        return response()->json(['ok' => true, 'content' => SiteContent::values()]);
    }
}
