<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    /**
     * Display a listing of announcements.
     */
    public function index(): JsonResponse
    {
        $items = Announcement::orderBy('display_order')->get();

        return ApiResponse::success($items->map(fn (Announcement $a) => $this->transform($a))->values());
    }

    /**
     * Store a newly created announcement in storage.
     */
    public function store(Request $request): JsonResponse
    {
        // Support UI form aliases: text/message/announcementMessage, highlightText/highlightBadge, link/linkUrl, linkText/linkLabel
        $request->merge([
            'text' => $request->input('text') ?? $request->input('message') ?? $request->input('announcementMessage'),
            'highlight_text' => $request->input('highlight_text') ?? $request->input('highlightText') ?? $request->input('highlightBadge'),
            'link' => $request->input('link') ?? $request->input('linkUrl') ?? '/shop',
            'link_text' => $request->input('link_text') ?? $request->input('linkText') ?? $request->input('linkLabel') ?? 'Check Offer',
        ]);

        $validated = $request->validate([
            'text' => ['required', 'string', 'max:255'],
            'highlight_text' => ['nullable', 'string', 'max:100'],
            'link' => ['nullable', 'string', 'max:500'],
            'link_text' => ['nullable', 'string', 'max:100'],
            'displayOrder' => ['nullable', 'integer', 'min:0'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $announcement = Announcement::create([
            'text' => $validated['text'],
            'highlight_text' => $validated['highlight_text'] ?? null,
            'link' => $validated['link'] ?? '/shop',
            'link_text' => $validated['link_text'] ?? 'Check Offer',
            'display_order' => (int)($validated['displayOrder'] ?? 0),
            'is_active' => (bool)($validated['isActive'] ?? true),
        ]);

        return ApiResponse::success($this->transform($announcement), 201);
    }

    /**
     * Update the specified announcement in storage.
     */
    public function update(Request $request, string $publicId): JsonResponse
    {
        $announcement = Announcement::where('public_id', $publicId)->firstOrFail();

        $merged = [];
        if ($request->has('text') || $request->has('message') || $request->has('announcementMessage')) {
            $merged['text'] = $request->input('text') ?? $request->input('message') ?? $request->input('announcementMessage');
        }
        if ($request->has('highlight_text') || $request->has('highlightText') || $request->has('highlightBadge')) {
            $merged['highlight_text'] = $request->input('highlight_text') ?? $request->input('highlightText') ?? $request->input('highlightBadge');
        }
        if ($request->has('link') || $request->has('linkUrl')) {
            $merged['link'] = $request->input('link') ?? $request->input('linkUrl');
        }
        if ($request->has('link_text') || $request->has('linkText') || $request->has('linkLabel')) {
            $merged['link_text'] = $request->input('link_text') ?? $request->input('linkText') ?? $request->input('linkLabel');
        }

        $request->merge($merged);

        $validated = $request->validate([
            'text' => ['sometimes', 'required', 'string', 'max:255'],
            'highlight_text' => ['nullable', 'string', 'max:100'],
            'link' => ['nullable', 'string', 'max:500'],
            'link_text' => ['nullable', 'string', 'max:100'],
            'displayOrder' => ['nullable', 'integer', 'min:0'],
            'isActive' => ['nullable', 'boolean'],
        ]);

        $data = [];
        if (isset($validated['text'])) $data['text'] = $validated['text'];
        if (array_key_exists('highlight_text', $validated)) $data['highlight_text'] = $validated['highlight_text'];
        if (array_key_exists('link', $validated)) $data['link'] = $validated['link'];
        if (array_key_exists('link_text', $validated)) $data['link_text'] = $validated['link_text'];
        if (isset($validated['displayOrder'])) $data['display_order'] = (int)$validated['displayOrder'];
        if (isset($validated['isActive'])) $data['is_active'] = (bool)$validated['isActive'];

        $announcement->update($data);

        return ApiResponse::success($this->transform($announcement));
    }

    /**
     * Remove the specified announcement from storage.
     */
    public function destroy(string $publicId): JsonResponse
    {
        $announcement = Announcement::where('public_id', $publicId)->firstOrFail();
        $announcement->delete();

        return ApiResponse::success(['deleted' => true, 'id' => $announcement->public_id]);
    }

    /**
     * Transform the announcement model for API responses.
     */
    private function transform(Announcement $a): array
    {
        return [
            'id' => $a->public_id,
            'text' => $a->text,
            'message' => $a->text,
            'announcementMessage' => $a->text,
            'highlightBadge' => $a->highlight_text ?: 'NEW',
            'highlightText' => $a->highlight_text ?: 'NEW',
            'link' => $a->link ?: '/shop',
            'linkUrl' => $a->link ?: '/shop',
            'linkLabel' => $a->link_text ?: 'Check Offer',
            'linkText' => $a->link_text ?: 'Check Offer',
            'displayOrder' => (int)$a->display_order,
            'isActive' => (bool)$a->is_active,
        ];
    }
}
