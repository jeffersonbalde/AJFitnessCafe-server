<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminSettingsController extends Controller
{
    /**
     * @var array<string, mixed>
     */
    private const DEFAULTS = [
        'delivery_fee_flat' => 50,
        'store_phone' => null,
        'store_email' => null,
        'store_address' => null,
        'business_hours' => null,
    ];

    public function index(Request $request): JsonResponse
    {
        $keys = array_keys(self::DEFAULTS);
        $rows = Setting::query()
            ->whereIn('key', $keys)
            ->get()
            ->pluck('value', 'key')
            ->all();

        $settings = self::DEFAULTS;
        foreach ($rows as $key => $value) {
            if ($key === 'delivery_fee_flat') {
                $settings[$key] = $value !== null ? (float) $value : self::DEFAULTS[$key];
                continue;
            }
            $settings[$key] = $value;
        }

        return response()->json(['data' => $settings]);
    }

    public function update(UpdateSettingsRequest $request, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        foreach (array_keys(self::DEFAULTS) as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            $value = $data[$key];
            if ($key === 'delivery_fee_flat' && $value !== null) {
                $value = (string) round((float) $value, 2);
            }

            Setting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $value !== null ? (string) $value : null,
                    'updated_by' => $request->user()?->id,
                ],
            );
        }

        $audit->log(
            action: 'admin.settings.updated',
            targetType: 'settings',
            targetId: 'global',
            meta: ['keys' => array_keys($data)],
            request: $request,
        );

        return $this->index($request);
    }
}

