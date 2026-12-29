<?php

namespace App\Http\Controllers;

use App\Http\Resources\ComponentDocResource;
use App\Jobs\GenerateTestCasesJob;
use App\Models\Component;
use App\Models\ComponentDoc;
use App\Services\FrontmatterParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class ComponentDocController extends Controller
{
    public function index(Component $component): AnonymousResourceCollection
    {
        return ComponentDocResource::collection(
            $component->docs()->orderByDesc('version')->get()
        );
    }

    public function store(Request $request, Component $component, FrontmatterParser $parser): JsonResponse
    {
        $markdown = '';

        if ($request->hasFile('file')) {
            $request->validate([
                'file' => ['required', 'file', 'max:512'],
            ]);

            $file = $request->file('file');
            $ext = strtolower((string) $file?->getClientOriginalExtension());
            if ($ext !== 'md') {
                throw ValidationException::withMessages([
                    'file' => ['Only Markdown (.md) files are allowed.'],
                ]);
            }

            $markdown = (string) file_get_contents($file->getRealPath());
        } else {
            $validated = $request->validate([
                'markdown_content' => ['required', 'string', 'max:524288'],
            ]);
            $markdown = $validated['markdown_content'];
        }

        $parsed = $parser->parseAndValidate($markdown);
        $nextVersion = ((int) $component->docs()->max('version')) + 1;

        $doc = $component->docs()->create([
            'version' => $nextVersion,
            'markdown_content' => $markdown,
            'frontmatter' => $parsed['frontmatter'],
            'content_hash' => hash('sha256', $markdown),
            'generation_status' => 'pending',
            'created_by' => $request->user()?->id,
        ]);

        $component->update(['current_doc_id' => $doc->id]);

        GenerateTestCasesJob::dispatch($doc);

        return (new ComponentDocResource($doc->fresh()))
            ->response()
            ->setStatusCode(201);
    }

    public function regenerate(Component $component, ComponentDoc $doc): JsonResponse
    {
        if ($doc->component_id !== $component->id) {
            return response()->json(['message' => 'Document does not belong to this component.'], 404);
        }

        $doc->update([
            'generation_status' => 'pending',
            'generation_error' => null,
        ]);

        GenerateTestCasesJob::dispatch($doc);

        return response()->json([
            'data' => new ComponentDocResource($doc->fresh()),
            'message' => 'AI test generation queued.',
        ]);
    }
}
