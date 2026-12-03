<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\HeroSlide;
use App\Rules\ValidImageOrUrl;
use App\Support\ApiResponse;
use App\Support\MediaHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HeroSlideController extends Controller
{
    /**
     * Display a listing of hero slides.
     */
    public function index(): JsonResponse
    {
        $slides = HeroSlide::orderBy('display_order')->get();

        return ApiResponse::success($slides->map(fn (HeroSlide $h) => $this->transform($h))->values());
    }

    /**
     * Store a newly created hero slide in storage.
     */
    public function store(Request $request): JsonResponse
    {
        // Support UI form field aliases: title/heading/mainHeading, desktopImage/imageUrl/image, ctaText/ctaLabel, ctaLink/ctaDestination
        $request->merge([
            'title' => $request->input('title') ?? $request->input('heading') ?? $request->input('mainHeading'),
            'subtitle' => $request->input('subtitle') ?? $request->input('subheading'),
            'badge_text' => $request->input('badgeText') ?? $request->input('badge_text'),
            'desktopImage' => $request->input('desktopImage') ?? $request->input('imageUrl') ?? $request->file('image') ?? $request->file('desktopImage'),
            'ctaText' => $request->input('ctaText') ?? $request->input('ctaLabel') ?? 'Shop Now',
            'ctaLink' => $request->input('ctaLink') ?? $request->input('ctaDestination') ?? '/shop',
        ]);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:190'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'badge_text' => ['nullable', 'string', 'max:100'],
            'desktopImage' => ['required', new ValidImageOrUrl()],
            'mobileImage' => ['nullable', new ValidImageOrUrl()],
            'ctaText' => ['nullable', 'string', 'max:100'],
            'ctaLink' => ['nullable', 'string', 'max:500'],
            'displayOrder' => ['nullable', 'integer', 'min:0'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $desktopImageUrl = $validated['desktopImage'];
        if ($request->hasFile('desktopImage')) {
            $path = $request->file('desktopImage')->store('media/heroes', 'public');
            $desktopImageUrl = MediaHelper::publicUrl($path);
        } elseif ($request->hasFile('image')) {
            $path = $request->file('image')->store('media/heroes', 'public');
            $desktopImageUrl = MediaHelper::publicUrl($path);
        } else {
            $desktopImageUrl = MediaHelper::publicUrl($desktopImageUrl);
        }

        $mobileImageUrl = $validated['mobileImage'] ?? null;
        if ($request->hasFile('mobileImage')) {
            $path = $request->file('mobileImage')->store('media/heroes', 'public');
            $mobileImageUrl = MediaHelper::publicUrl($path);
        } elseif ($mobileImageUrl) {
            $mobileImageUrl = MediaHelper::publicUrl($mobileImageUrl);
        }

        $slide = HeroSlide::create([
            'badge_text' => $validated['badge_text'] ?? null,
            'title' => $validated['title'],
            'subtitle' => $validated['subtitle'] ?? null,
            'desktop_image' => $desktopImageUrl,
            'mobile_image' => $mobileImageUrl ?: $desktopImageUrl,
            'cta_text' => $validated['ctaText'] ?? 'Shop Now',
            'cta_link' => $validated['ctaLink'] ?? '/shop',
            'display_order' => (int)($validated['displayOrder'] ?? 0),
            'is_active' => (bool)($validated['isActive'] ?? true),
        ]);

        return ApiResponse::success($this->transform($slide), 201);
    }

    /**
     * Update the specified hero slide in storage.
     */
    public function update(Request $request, string $publicId): JsonResponse
    {
        $slide = HeroSlide::where('public_id', $publicId)->firstOrFail();

        $merged = [];
        if ($request->has('title') || $request->has('heading') || $request->has('mainHeading')) {
            $merged['title'] = $request->input('title') ?? $request->input('heading') ?? $request->input('mainHeading');
        }
        if ($request->has('subtitle') || $request->has('subheading')) {
            $merged['subtitle'] = $request->input('subtitle') ?? $request->input('subheading');
        }
        if ($request->has('badgeText') || $request->has('badge_text')) {
            $merged['badge_text'] = $request->input('badgeText') ?? $request->input('badge_text');
        }
        if ($request->has('desktopImage') || $request->has('imageUrl') || $request->hasFile('image') || $request->hasFile('desktopImage')) {
            $merged['desktopImage'] = $request->input('desktopImage') ?? $request->input('imageUrl') ?? $request->file('image') ?? $request->file('desktopImage');
        }
        if ($request->has('ctaText') || $request->has('ctaLabel')) {
            $merged['ctaText'] = $request->input('ctaText') ?? $request->input('ctaLabel');
        }
        if ($request->has('ctaLink') || $request->has('ctaDestination')) {
            $merged['ctaLink'] = $request->input('ctaLink') ?? $request->input('ctaDestination');
        }

        $request->merge($merged);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:190'],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'badge_text' => ['nullable', 'string', 'max:100'],
            'desktopImage' => ['sometimes', 'required', new ValidImageOrUrl()],
            'mobileImage' => ['nullable', new ValidImageOrUrl()],
            'ctaText' => ['nullable', 'string', 'max:100'],
            'ctaLink' => ['nullable', 'string', 'max:500'],
            'displayOrder' => ['nullable', 'integer', 'min:0'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $data = [];
        if (isset($validated['title'])) $data['title'] = $validated['title'];
        if (array_key_exists('subtitle', $validated)) $data['subtitle'] = $validated['subtitle'];
        if (array_key_exists('badge_text', $validated)) $data['badge_text'] = $validated['badge_text'];

        if ($request->hasFile('desktopImage')) {
            $path = $request->file('desktopImage')->store('media/heroes', 'public');
            $data['desktop_image'] = MediaHelper::publicUrl($path);
        } elseif ($request->hasFile('image')) {
            $path = $request->file('image')->store('media/heroes', 'public');
            $data['desktop_image'] = MediaHelper::publicUrl($path);
        } elseif (isset($validated['desktopImage'])) {
            $data['desktop_image'] = MediaHelper::publicUrl($validated['desktopImage']);
        }

        if ($request->hasFile('mobileImage')) {
            $path = $request->file('mobileImage')->store('media/heroes', 'public');
            $data['mobile_image'] = MediaHelper::publicUrl($path);
        } elseif (array_key_exists('mobileImage', $validated)) {
            $data['mobile_image'] = MediaHelper::publicUrl($validated['mobileImage']);
        }

        if (array_key_exists('ctaText', $validated)) $data['cta_text'] = $validated['ctaText'];
        if (array_key_exists('ctaLink', $validated)) $data['cta_link'] = $validated['ctaLink'];
        if (isset($validated['displayOrder'])) $data['display_order'] = (int)$validated['displayOrder'];
        if (isset($validated['isActive'])) $data['is_active'] = (bool)$validated['isActive'];

        $slide->update($data);

        return ApiResponse::success($this->transform($slide));
    }

    /**
     * Remove the specified hero slide from storage.
     */
    public function destroy(string $publicId): JsonResponse
    {
        $slide = HeroSlide::where('public_id', $publicId)->firstOrFail();
        $slide->delete();

        return ApiResponse::success(['deleted' => true, 'id' => $slide->public_id]);
    }

    /**
     * Transform the hero slide model for API responses.
     */
    private function transform(HeroSlide $h): array
    {
        return [
            'id' => $h->public_id,
            'badgeText' => $h->badge_text ?: 'FESTIVE EDIT',
            'title' => $h->title,
            'heading' => $h->title,
            'mainHeading' => $h->title,
            'subtitle' => $h->subtitle,
            'subheading' => $h->subtitle,
            'desktopImage' => $h->desktop_image,
            'imageUrl' => $h->desktop_image,
            'mobileImage' => $h->mobile_image ?: $h->desktop_image,
            'ctaText' => $h->cta_text ?: 'Shop Now',
            'ctaLabel' => $h->cta_text ?: 'Shop Now',
            'ctaLink' => $h->cta_link ?: '/shop',
            'ctaDestination' => $h->cta_link ?: '/shop',
            'displayOrder' => (int)$h->display_order,
            'isActive' => (bool)$h->is_active,
        ];
    }
}
