<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function index()
    {
        return ApiResponse::success(StoreSetting::getPublicSettings());
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'brandName' => 'nullable|string|max:100',
            'tagline' => 'nullable|string|max:255',
            'supportEmail' => 'nullable|email|max:150',
            'supportPhone' => 'nullable|string|max:50',
            'freeShippingThreshold' => 'nullable|numeric|min:0',
            'currencySymbol' => 'nullable|string|max:10',
            'instagramHandle' => 'nullable|string|max:100',
            'codAvailable' => 'nullable|boolean',
            'giftBoxPrice' => 'nullable|numeric|min:0',
        ]);

        foreach ($validated as $key => $value) {
            StoreSetting::setSetting($key, $value);
        }

        AuditLogger::log('admin.settings_updated', 'success', $request->user(), 'store_settings', null, [
            'updated_keys' => array_keys($validated),
        ], $request);

        return ApiResponse::success(StoreSetting::getPublicSettings());
    }
}

