<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Content;
use Illuminate\Http\Request;

class ContentController extends Controller
{
    public function index(Request $request)
    {
        $tenant = app('tenant');

        $contents = Content::where('tenant_id', $tenant->id)
            ->latest()
            ->paginate(20);

        return response()->json($contents);
    }

    public function store(Request $request)
    {
        $tenant = app('tenant');

        $validated = $request->validate([
            'type' => 'required|in:product,blog,promotion,event,news',
            'title' => 'required|string|max:255',
            'content' => 'required|string',
            'excerpt' => 'nullable|string',
            'featured_image' => 'nullable|string',
            'status' => 'nullable|in:draft,scheduled,published',
            'scheduled_at' => 'nullable|date',
            'tags' => 'nullable|array',
        ]);

        $content = $tenant->contents()->create($validated);

        return response()->json($content, 201);
    }

    public function show(Content $content)
    {
        return response()->json($content->load('platformVersions'));
    }

    public function update(Request $request, Content $content)
    {
        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'content' => 'sometimes|string',
            'excerpt' => 'nullable|string',
            'featured_image' => 'nullable|string',
            'status' => 'sometimes|in:draft,scheduled,published',
            'scheduled_at' => 'nullable|date',
            'tags' => 'nullable|array',
        ]);

        $content->update($validated);

        return response()->json($content);
    }

    public function destroy(Content $content)
    {
        $content->delete();

        return response()->json(['message' => 'Content deleted']);
    }

    public function adapt(Content $content)
    {
        $adaptedContent = app(\App\Services\PlatformAdaptationService::class)->adaptContent($content);

        return response()->json($adaptedContent);
    }
}
