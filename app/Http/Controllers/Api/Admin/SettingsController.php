<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Api\\Admin;

use App\\Models\\Media;
use App\\Models\\Setting;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Routing\\Controller;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\Validation\\Rule;

final class SettingsController extends Controller
{
    private const KEYS = [
        'site_name', 'site_description', 'contact_email', 'contact_phone',
        'address', 'logo_media_id', 'social_links',
    ];

    public function show(): JsonResponse
    {
        $stored = Setting::query()->whereIn('key', self::KEYS)->pluck('value', 'key');

        return response()->json(['data' => [
            'site_name' => $stored['site_name'] ?? ['value' => 'یا فاطمه'],
            'site_description' => $stored['site_description'] ?? ['value' => ''],
            'contact_email' => $stored['contact_email'] ?? ['value' => ''],
            'contact_phone' => $stored['contact_phone'] ?? ['value' => ''],
            'address' => $stored['address'] ?? ['value' => ''],
            'logo_media_id' => $stored['logo_media_id'] ?? ['value' => null],
            'social_links' => $stored['social_links'] ?? ['value' => []],
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'site_name' => ['sometimes', 'string', 'max:160'],
            'site_description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'logo_media_id' => ['sometimes', 'nullable', 'integer', Rule::exists('media', 'id')->where(fn ($q) => $q->where('mime_type', 'like', 'image/%'))],
            'social_links' => ['sometimes', 'array', 'max:10'],
            'social_links.*.label' => ['required', 'string', 'max:80'],
            'social_links.*.url' => ['required', 'url', 'max:2048'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach ($data as $key => $value) {
                Setting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => ['value' => $value]],
                );
            }
        });

        return $this->show();
    }
}
