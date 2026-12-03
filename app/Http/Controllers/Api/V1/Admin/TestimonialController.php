<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Testimonial;
use App\Rules\ValidImageOrUrl;
use App\Support\ApiResponse;
use App\Support\MediaHelper;
use Illuminate\Http\Request;

class TestimonialController extends Controller
{
    public function index()
    {
        $items = Testimonial::orderBy('display_order')->get();
        return ApiResponse::success($items->map(fn($t) => $this->transform($t))->values());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'authorName' => 'required|string|max:150',
            'location' => 'nullable|string|max:150',
            'rating' => 'required|integer|min:1|max:5',
            'content' => 'required|string',
            'authorImage' => ['nullable', new ValidImageOrUrl()],
            'displayOrder' => 'nullable|integer',
            'isActive' => 'nullable|boolean',
        ]);

        $testimonial = Testimonial::create([
            'author_name' => $validated['authorName'],
            'location' => $validated['location'] ?? null,
            'rating' => $validated['rating'],
            'content' => $validated['content'],
            'author_image' => isset($validated['authorImage']) ? MediaHelper::publicUrl($validated['authorImage']) : null,
            'display_order' => $validated['displayOrder'] ?? 0,
            'is_active' => $validated['isActive'] ?? true,
        ]);

        return ApiResponse::success($this->transform($testimonial), 201);
    }

    public function update(Request $request, string $publicId)
    {
        $testimonial = Testimonial::where('public_id', $publicId)->firstOrFail();

        $validated = $request->validate([
            'authorName' => 'sometimes|required|string|max:150',
            'location' => 'nullable|string|max:150',
            'rating' => 'sometimes|required|integer|min:1|max:5',
            'content' => 'sometimes|required|string',
            'authorImage' => ['nullable', new ValidImageOrUrl()],
            'displayOrder' => 'nullable|integer',
            'isActive' => 'nullable|boolean',
        ]);

        $data = [];
        if (isset($validated['authorName'])) $data['author_name'] = $validated['authorName'];
        if (array_key_exists('location', $validated)) $data['location'] = $validated['location'];
        if (isset($validated['rating'])) $data['rating'] = $validated['rating'];
        if (isset($validated['content'])) $data['content'] = $validated['content'];
        if (array_key_exists('authorImage', $validated)) {
            $data['author_image'] = $validated['authorImage'] ? MediaHelper::publicUrl($validated['authorImage']) : null;
        }
        if (isset($validated['displayOrder'])) $data['display_order'] = $validated['displayOrder'];
        if (isset($validated['isActive'])) $data['is_active'] = $validated['isActive'];

        $testimonial->update($data);

        return ApiResponse::success($this->transform($testimonial));
    }

    public function destroy(string $publicId)
    {
        $testimonial = Testimonial::where('public_id', $publicId)->firstOrFail();
        $testimonial->delete();

        return ApiResponse::success(['deleted' => true]);
    }

    private function transform(Testimonial $t): array
    {
        return [
            'id' => $t->public_id,
            'authorName' => $t->author_name,
            'location' => $t->location,
            'rating' => $t->rating,
            'content' => $t->content,
            'authorImage' => $t->author_image,
            'displayOrder' => $t->display_order,
            'isActive' => $t->is_active,
        ];
    }
}

