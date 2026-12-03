<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Campaign;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function index(Request $request)
    {
        $campaigns = Campaign::active()
            ->orderBy('display_order')
            ->get();

        $data = $campaigns->map(fn($c) => $this->transform($c))->values();

        return ApiResponse::success($data);
    }

    public function show(string $slug)
    {
        $campaign = Campaign::where('slug', $slug)
            ->where('status', 'active')
            ->with(['products' => function ($q) {
                $q->where('status', 'active')
                    ->with(['brand', 'categories', 'tags', 'images', 'variants.inventories']);
            }])
            ->firstOrFail();

        $data = $this->transform($campaign, true);

        return ApiResponse::success($data);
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
        ];

        if ($withProducts) {
            $res['products'] = ProductResource::collection($c->products)->resolve();
        }

        return $res;
    }
}

