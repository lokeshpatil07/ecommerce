<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\HomepageSection;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HomepageSectionController extends Controller
{
    public function index(): JsonResponse
    {
        $sections = HomepageSection::orderBy('display_order')->get();
        return response()->json([
            'success' => true,
            'data' => $sections->map(fn($s) => $this->transform($s))->values(),
            'meta' => null,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => 'required|string|max:80|unique:homepage_sections,key',
            'title' => 'required|string|max:150',
            'subtitle' => 'nullable|string|max:255',
            'productCount' => 'nullable|integer|min:1|max:50',
            'product_count' => 'nullable|integer|min:1|max:50',
            'displayOrder' => 'nullable|integer',
            'display_order' => 'nullable|integer',
            'isEnabled' => 'nullable|boolean',
            'is_enabled' => 'nullable|boolean',
            'filterType' => ['nullable', Rule::in(['tag', 'category', 'campaign'])],
            'filter_type' => ['nullable', Rule::in(['tag', 'category', 'campaign'])],
            'filterValue' => 'nullable|string|max:150',
            'filter_value' => 'nullable|string|max:150',
        ]);

        $section = HomepageSection::create([
            'key' => $validated['key'],
            'title' => $validated['title'],
            'subtitle' => $validated['subtitle'] ?? null,
            'product_count' => $request->input('productCount', $request->input('product_count', 8)),
            'display_order' => $request->input('displayOrder', $request->input('display_order', 0)),
            'is_enabled' => $request->input('isEnabled', $request->input('is_enabled', true)),
            'filter_type' => $request->input('filterType', $request->input('filter_type', 'tag')),
            'filter_value' => $request->input('filterValue', $request->input('filter_value')),
        ]);

        return response()->json([
            'success' => true,
            'data' => $this->transform($section),
            'meta' => null,
        ], 201);
    }

    public function update(Request $request, string $publicId): JsonResponse
    {
        $section = HomepageSection::where('public_id', $publicId)->firstOrFail();

        $request->validate([
            'key' => ['sometimes', 'nullable', 'string', 'max:80', Rule::unique('homepage_sections', 'key')->ignore($section->id)],
            'title' => 'sometimes|required|string|max:150',
            'subtitle' => 'nullable|string|max:255',
            'productCount' => 'nullable|integer|min:1|max:50',
            'product_count' => 'nullable|integer|min:1|max:50',
            'displayOrder' => 'nullable|integer',
            'display_order' => 'nullable|integer',
            'isEnabled' => 'nullable|boolean',
            'is_enabled' => 'nullable|boolean',
            'filterType' => ['nullable', Rule::in(['tag', 'category', 'campaign'])],
            'filter_type' => ['nullable', Rule::in(['tag', 'category', 'campaign'])],
            'filterValue' => 'nullable|string|max:150',
            'filter_value' => 'nullable|string|max:150',
        ]);

        $data = [];
        if ($request->has('key')) $data['key'] = $request->input('key');
        if ($request->has('title')) $data['title'] = $request->input('title');
        if ($request->has('subtitle')) $data['subtitle'] = $request->input('subtitle');
        if ($request->has('productCount') || $request->has('product_count')) {
            $data['product_count'] = $request->input('productCount', $request->input('product_count'));
        }
        if ($request->has('isEnabled') || $request->has('is_enabled')) {
            $data['is_enabled'] = $request->input('isEnabled', $request->input('is_enabled'));
        }
        if ($request->has('filterType') || $request->has('filter_type')) {
            $data['filter_type'] = $request->input('filterType', $request->input('filter_type'));
        }
        if ($request->has('filterValue') || $request->has('filter_value')) {
            $data['filter_value'] = $request->input('filterValue', $request->input('filter_value'));
        }

        if ($request->has('displayOrder') || $request->has('display_order')) {
            $newOrder = (int)$request->input('displayOrder', $request->input('display_order'));
            $data['display_order'] = $newOrder;

            DB::transaction(function () use ($section, $newOrder, $data) {
                // Shift all other sections that have display_order >= newOrder
                HomepageSection::where('id', '!=', $section->id)
                    ->where('display_order', '>=', $newOrder)
                    ->increment('display_order');

                $section->update($data);

                // Cleanly normalize all remaining sections so there are zero duplicate displayOrders
                $all = HomepageSection::where('id', '!=', $section->id)
                    ->orderBy('display_order')
                    ->orderBy('id')
                    ->get();

                $currentSeq = 0;
                foreach ($all as $item) {
                    if ($currentSeq === $newOrder) {
                        $currentSeq++; // reserve $newOrder for the targeted section
                    }
                    if ($item->display_order !== $currentSeq) {
                        $item->update(['display_order' => $currentSeq]);
                    }
                    $currentSeq++;
                }
            });

            return response()->json([
                'success' => true,
                'data' => $this->transform($section->fresh()),
                'meta' => null,
            ]);
        }

        $section->update($data);

        return response()->json([
            'success' => true,
            'data' => $this->transform($section->fresh()),
            'meta' => null,
        ]);
    }

    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'sectionIds' => 'required|array|min:1',
            'sectionIds.*' => 'required|string|exists:homepage_sections,public_id',
        ]);

        // Ensure IDs are unique
        if (count($validated['sectionIds']) !== count(array_unique($validated['sectionIds']))) {
            return ApiResponse::error('VALIDATION_ERROR', 'Section IDs must be unique.', 422);
        }

        DB::transaction(function () use ($validated) {
            foreach ($validated['sectionIds'] as $order => $publicId) {
                HomepageSection::where('public_id', $publicId)->update(['display_order' => $order]);
            }
        });

        $sections = HomepageSection::orderBy('display_order')->get();
        return response()->json([
            'success' => true,
            'message' => 'Sections reordered successfully',
            'data' => $sections->map(fn($s) => $this->transform($s))->values(),
            'meta' => null,
        ]);
    }

    public function destroy(string $publicId): JsonResponse
    {
        $section = HomepageSection::where('public_id', $publicId)->firstOrFail();
        $section->delete();

        return response()->json([
            'success' => true,
            'message' => 'Homepage section deleted successfully',
            'data' => null,
            'meta' => null,
        ]);
    }

    private function transform(HomepageSection $s): array
    {
        return [
            'id' => $s->public_id,
            'key' => $s->key,
            'title' => $s->title,
            'subtitle' => $s->subtitle,
            'productCount' => $s->product_count,
            'displayOrder' => $s->display_order,
            'isEnabled' => $s->is_enabled,
            'filterType' => $s->filter_type,
            'filterValue' => $s->filter_value,
        ];
    }
}


