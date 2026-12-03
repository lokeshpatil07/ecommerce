<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Campaign;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        $campaigns = Campaign::orderBy('display_order')->get();
        return ApiResponse::success($campaigns->map(fn($c) => $this->transform($c))->values());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => 'required|string|max:190',
            'slug' => 'nullable|string|max:190|unique:campaigns,slug',
            'description' => 'nullable|string',
            'bannerDesktop' => 'nullable|url|max:2048',
            'bannerMobile' => 'nullable|url|max:2048',
            'status' => ['required', Rule::in(['draft', 'scheduled', 'active', 'paused', 'expired'])],
            'startDate' => 'nullable|date',
            'endDate' => 'nullable|date|after_or_equal:startDate',
            'discountPercentage' => 'nullable|numeric|min:0|max:100',
            'displayOrder' => 'nullable|integer',
        ]);

        $campaign = Campaign::create([
            'title' => $validated['title'],
            'slug' => $validated['slug'] ?? Str::slug($validated['title']),
            'description' => $validated['description'] ?? null,
            'banner_desktop' => $validated['bannerDesktop'] ?? null,
            'banner_mobile' => $validated['bannerMobile'] ?? null,
            'status' => $validated['status'],
            'start_date' => $validated['startDate'] ?? null,
            'end_date' => $validated['endDate'] ?? null,
            'discount_percentage' => $validated['discountPercentage'] ?? null,
            'display_order' => $validated['displayOrder'] ?? 0,
        ]);

        return ApiResponse::success($this->transform($campaign), 201);
    }

    public function show(string $publicId)
    {
        $campaign = Campaign::where('public_id', $publicId)
            ->with(['products' => fn($q) => $q->with(['brand', 'categories', 'tags', 'images', 'variants.inventories'])])
            ->firstOrFail();

        return ApiResponse::success($this->transform($campaign, true));
    }

    public function update(Request $request, string $publicId)
    {
        $campaign = Campaign::where('public_id', $publicId)->firstOrFail();

        $validated = $request->validate([
            'title' => 'sometimes|required|string|max:190',
            'slug' => ['sometimes', 'required', 'string', 'max:190', Rule::unique('campaigns', 'slug')->ignore($campaign->id)],
            'description' => 'nullable|string',
            'bannerDesktop' => 'nullable|url|max:2048',
            'bannerMobile' => 'nullable|url|max:2048',
            'status' => ['sometimes', Rule::in(['draft', 'scheduled', 'active', 'paused', 'expired'])],
            'startDate' => 'nullable|date',
            'endDate' => 'nullable|date',
            'discountPercentage' => 'nullable|numeric|min:0|max:100',
            'displayOrder' => 'nullable|integer',
        ]);

        $data = [];
        if (isset($validated['title'])) $data['title'] = $validated['title'];
        if (isset($validated['slug'])) $data['slug'] = $validated['slug'];
        if (array_key_exists('description', $validated)) $data['description'] = $validated['description'];
        if (array_key_exists('bannerDesktop', $validated)) $data['banner_desktop'] = $validated['bannerDesktop'];
        if (array_key_exists('bannerMobile', $validated)) $data['banner_mobile'] = $validated['bannerMobile'];
        if (isset($validated['status'])) $data['status'] = $validated['status'];
        if (array_key_exists('startDate', $validated)) $data['start_date'] = $validated['startDate'];
        if (array_key_exists('endDate', $validated)) $data['end_date'] = $validated['endDate'];
        if (array_key_exists('discountPercentage', $validated)) $data['discount_percentage'] = $validated['discountPercentage'];
        if (isset($validated['displayOrder'])) $data['display_order'] = $validated['displayOrder'];

        $campaign->update($data);

        return ApiResponse::success($this->transform($campaign));
    }

    public function destroy(string $publicId)
    {
        $campaign = Campaign::where('public_id', $publicId)->firstOrFail();
        $campaign->products()->detach();
        $campaign->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    public function syncProducts(Request $request, string $publicId)
    {
        $campaign = Campaign::where('public_id', $publicId)->firstOrFail();

        $validated = $request->validate([
            'productIds' => 'required|array',
            'productIds.*' => 'required|string|exists:products,public_id',
        ]);

        $productDbIds = Product::whereIn('public_id', $validated['productIds'])->pluck('id');
        
        $syncData = [];
        foreach ($productDbIds as $index => $id) {
            $syncData[$id] = ['display_order' => $index];
        }

        $campaign->products()->sync($syncData);

        return ApiResponse::success([
            'campaignId' => $campaign->public_id,
            'syncedCount' => count($syncData),
        ]);
    }

    public function removeProduct(string $publicId, string $productId)
    {
        $campaign = Campaign::where('public_id', $publicId)->firstOrFail();
        $product = Product::where('public_id', $productId)->firstOrFail();

        $campaign->products()->detach($product->id);

        return ApiResponse::success(['removed' => true]);
    }

    private function transform(Campaign $c, bool $withProducts = false): array
    {
        $res = [
            'id' => $c->public_id,
            'title' => $c->title,
            'slug' => $c->slug,
            'description' => $c->description,
            'bannerDesktop' => $c->banner_desktop,
            'bannerMobile' => $c->banner_mobile,
            'status' => $c->status,
            'discountPercentage' => $c->discount_percentage ? (float)$c->discount_percentage : null,
            'displayOrder' => $c->display_order,
            'startDate' => $c->start_date?->toISOString(),
            'endDate' => $c->end_date?->toISOString(),
            'productCount' => $c->products()->count(),
        ];

        if ($withProducts) {
            $res['products'] = ProductResource::collection($c->products)->resolve();
        }

        return $res;
    }
}

