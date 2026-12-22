<?php

namespace App\Http\Controllers;

use App\Models\ChargeEntry;
use App\Models\Channel;
use App\Models\ImportJob;
use App\Models\Product;
use App\Models\Store;
use App\Support\TrueMargin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ImportController extends Controller
{
    const TEMPLATE_HEADERS = ['date', 'platform', 'store_id', 'store_name', 'city', 'sku', 'qty', 'gross_sales', 'commission', 'delivery_fee', 'promo_funding', 'payment_status', 'invoice_ref'];

    private function wid(Request $request): string
    {
        return $this->requireWorkspace($request);
    }

    public function template(Request $request): Response
    {
        $lines = [implode(',', self::TEMPLATE_HEADERS)];
        $lines[] = '2025-12-16,Blinkit,BS-102,Blinkit - Delhi,Delhi,GC-VC-30,100,49900,15968,0,3992,settled,INV-001';
        $lines[] = '2025-12-16,Zepto,ZP-202,Zepto - Noida,Noida,GC-VC-30,80,49900,19960,0,8982,settled,INV-002';

        return response(implode("\n", $lines))
            ->header('Content-Type', 'text/csv')
            ->header('Content-Disposition', 'attachment; filename=truemargin-qc-template.csv');
    }

    public function upload(Request $request): JsonResponse
    {
        $wid = $this->wid($request);
        $plan = TrueMargin::getPlan($wid);
        $usage = TrueMargin::planUsage($wid);

        if ($usage['imports_used'] >= TrueMargin::PLANS[$plan]['imports_per_month']) {
            return response()->json(['error' => 'Monthly file upload limit reached (' . TrueMargin::PLANS[$plan]['imports_per_month'] . ' on ' . TrueMargin::PLANS[$plan]['name'] . ' plan). Please upgrade.'], 403);
        }

        $file = $request->file('file');
        if (!$file) {
            return response()->json(['error' => 'Please select a CSV file'], 400);
        }

        $content = file_get_contents($file->getRealPath());
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $rows = [];
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $header = null;
        while (($line = fgetcsv($handle)) !== false) {
            if ($header === null) {
                $header = array_map(fn ($h) => strtolower(trim($h)), $line);
                continue;
            }
            if (count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = array_combine($header, array_pad($line, count($header), ''));
        }
        fclose($handle);

        if ($header === null) {
            return response()->json(['error' => 'File is empty or not a valid CSV'], 400);
        }

        $knownSkus = Product::where('workspace_id', $wid)->pluck('id', 'code')->all();
        $knownStores = Store::where('workspace_id', $wid)->pluck('id', 'store_code')->all();

        $errors = [];
        $valid = 0;
        $parsed = [];

        foreach ($rows as $i => $r) {
            $idx = $i + 2;
            $r = array_map(fn ($v) => trim((string) $v), $r);
            $rowErrors = [];
            $sku = $r['sku'] ?? '';
            $store = $r['store_id'] ?? '';
            $plat = $r['platform'] ?? '';

            if (!isset($knownSkus[$sku])) {
                $sug = null;
                $u = strtoupper($sku);
                foreach (array_keys($knownSkus) as $code) {
                    if (str_contains($code, $u) || str_contains($u, $code)) {
                        $sug = $code;
                        break;
                    }
                }
                $rowErrors[] = ['row' => $idx, 'column' => 'sku', 'raw' => $sku, 'error' => 'Product code not found', 'suggestion' => $sug ? "Did you mean $sug?" : 'Check product code'];
            }
            if (!isset($knownStores[$store])) {
                $rowErrors[] = ['row' => $idx, 'column' => 'store_id', 'raw' => $store, 'error' => 'Store code not found', 'suggestion' => 'Check store code'];
            }
            if (!in_array($plat, TrueMargin::PLATFORMS, true)) {
                $rowErrors[] = ['row' => $idx, 'column' => 'platform', 'raw' => $plat, 'error' => 'Platform must be Blinkit, Zepto, Swiggy Instamart or Flipkart Minutes', 'suggestion' => ''];
            }

            $gross = (int) floatval($r['gross_sales'] ?? 0);
            $comm = (int) floatval($r['commission'] ?? 0);
            if ($comm > $gross && $gross > 0) {
                $rowErrors[] = ['row' => $idx, 'column' => 'commission', 'raw' => $r['commission'] ?? '', 'error' => 'Platform charge cannot be more than sales', 'suggestion' => ''];
            }

            if ($rowErrors) {
                array_push($errors, ...$rowErrors);
            } else {
                $valid++;
                $parsed[] = $r;
            }
        }

        $jobId = (string) Str::uuid();
        ImportJob::create([
            'id' => $jobId,
            'workspace_id' => $wid,
            'file_name' => $file->getClientOriginalName(),
            'status' => 'validated',
            'rows_total' => count($rows),
            'rows_valid' => $valid,
            'rows_rejected' => count($rows) - $valid,
            'errors_json' => json_encode(array_slice($errors, 0, 50)),
        ]);

        Storage::disk('local')->put("import_{$jobId}.json", json_encode($parsed));

        return response()->json([
            'job_id' => $jobId,
            'file_name' => $file->getClientOriginalName(),
            'rows_total' => count($rows),
            'rows_valid' => $valid,
            'rows_rejected' => count($rows) - $valid,
            'errors' => array_slice($errors, 0, 50),
            'status' => 'validated',
        ]);
    }

    public function commit(Request $request, string $jobId): JsonResponse
    {
        $wid = $this->wid($request);
        $job = ImportJob::where('id', $jobId)->where('workspace_id', $wid)->first();
        if (!$job) {
            return response()->json(['error' => 'Import job not found'], 404);
        }
        if (!Storage::disk('local')->exists("import_{$jobId}.json")) {
            return response()->json(['error' => 'Import data expired. Please upload again.'], 400);
        }
        $parsed = json_decode(Storage::disk('local')->get("import_{$jobId}.json"), true) ?: [];

        $knownSkus = Product::where('workspace_id', $wid)->get()->keyBy('code')->all();
        $knownStores = Store::where('workspace_id', $wid)->get()->keyBy('store_code')->all();
        $chanByName = Channel::where('workspace_id', $wid)->pluck('id', 'name')->all();

        $loaded = 0;
        foreach ($parsed as $r) {
            $prod = $knownSkus[$r['sku']] ?? null;
            $store = $knownStores[$r['store_id']] ?? null;
            if (!$prod || !$store) {
                continue;
            }
            $qty = (int) floatval($r['qty'] ?? 1);
            $grossUnit = (int) floatval($r['gross_sales'] ?? 0);
            $commUnit = (int) floatval($r['commission'] ?? 0);
            $promoUnit = (int) floatval($r['promo_funding'] ?? 0);

            $cogsUnit = (int) $prod->cost_paise;
            $charges = [
                ['gross_sales', $grossUnit * $qty],
                ['commission', -$commUnit * $qty],
                ['promo_funding', -$promoUnit * $qty],
                ['cogs', -$cogsUnit * $qty],
            ];
            foreach ($charges as [$ct, $amt]) {
                ChargeEntry::create([
                    'id' => (string) Str::uuid(),
                    'workspace_id' => $wid,
                    'channel_id' => $chanByName[$r['platform']] ?? null,
                    'product_id' => $prod->id,
                    'store_id' => $store->id,
                    'charge_type' => $ct,
                    'amount_paise' => $amt,
                    'occurred_at' => $r['date'] ?? '2025-12-16',
                    'source' => 'csv_import',
                    'external_ref' => $r['invoice_ref'] ?? $jobId,
                ]);
            }
            $loaded++;
        }

        $job->update(['status' => 'loaded']);
        Storage::disk('local')->delete("import_{$jobId}.json");

        return response()->json(['ok' => true, 'rows_loaded' => $loaded, 'status' => 'loaded', 'message' => $loaded . ' rows added. Dashboard is updated.']);
    }
}
