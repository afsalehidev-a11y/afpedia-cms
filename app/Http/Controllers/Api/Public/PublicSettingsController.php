<?php

declare(strict_types=1);

namespace App\\Http\\Controllers\\Api\\Public;

use App\\Models\\Setting;
use Illuminate\\Http\\JsonResponse;
use Illuminate\\Routing\\Controller;

final class PublicSettingsController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $keys = ['site_name', 'site_description', 'contact_email', 'contact_phone', 'address', 'logo_media_id', 'social_links'];
        $stored = Setting::query()->whereIn('key', $keys)->pluck('value', 'key');

        $data = [];
        foreach ($keys as $key) {
            $data[$key] = $stored[$key]['value'] ?? ($key === 'social_links' ? [] : null);
        }

        return response()->json(['data' => $data]);
    }
}
