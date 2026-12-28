<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\ActivityLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SettingController extends Controller
{
    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Setting::class);

        return response()->json(['data' => Setting::query()->orderBy('key')->get()]);
    }

    public function update(UpdateSettingsRequest $request, ActivityLogger $audit): JsonResponse
    {
        $changed = [];
        foreach ($request->validated('settings') as $item) {
            $value = $item['value'] ?? null;

            if (($item['type'] ?? 'string') === 'boolean') {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 'true' : 'false';
            } elseif (is_array($value)) {
                $value = json_encode($value);
            } else {
                $value = (string) ($value ?? '');
            }

            $changed[] = Setting::updateOrCreate(
                ['key' => $item['key']],
                [
                    'value' => $value,
                    'type' => $item['type'] ?? 'string',
                ],
            );
        }
        $audit->log('settings.updated', null, null, ['keys' => array_column($request->validated('settings'), 'key')], $request);

        return response()->json(['data' => $changed]);
    }
}
