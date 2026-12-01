<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Application\Content\ContentPublicationService;
use App\Models\Application;
use App\Models\Content;
use App\Models\ContentTranslation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ApplicationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'locale' => ['sometimes', 'string', 'max:12'],
            'status' => ['sometimes', Rule::in(['draft', 'published'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $query = Application::query()
            ->whereHas('content', fn ($content) => $content->where('type', 'application'))
            ->with(['content.translations', 'translations', 'downloads'])
            ->latest();

        if (isset($filters['locale'])) {
            $query->whereHas('content.translations', fn ($translations) => $translations->where('locale', $filters['locale']));
        }

        if (isset($filters['status'])) {
            $query->whereHas('content.translations', fn ($translations) => $translations->where('status', $filters['status']));
        }

        $applications = $query->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'data' => $applications->getCollection()->map(fn (Application $application) => $this->applicationData($application)),
            'meta' => [
                'current_page' => $applications->currentPage(),
                'last_page' => $applications->lastPage(),
                'per_page' => $applications->perPage(),
                'total' => $applications->total(),
            ],
        ]);
    }

    public function store(Request $request, ContentPublicationService $publication): JsonResponse
    {
        $data = $this->validatedData($request, true);

        $application = DB::transaction(function () use ($data, $request, $publication): Application {
            $content = Content::query()->create([
                'type' => 'application',
                'author_id' => $request->user()->getKey(),
            ]);

            $contentTranslation = $content->translations()->create([
                'locale' => $data['locale'],
                'title' => $data['title'],
                'slug' => $data['slug'],
                'excerpt' => $data['excerpt'] ?? null,
                'body' => $data['body'] ?? null,
                'seo_title' => $data['seo_title'] ?? null,
                'seo_description' => $data['seo_description'] ?? null,
                'status' => 'draft',
            ]);

            $application = $content->application()->create($this->applicationAttributes($data));
            $application->translations()->create($this->translationAttributes($data, $application->getKey()));
            $this->replaceDownloads($application, $data['downloads'] ?? []);

            if (($data['status'] ?? 'draft') === 'published') {
                $publication->publish($contentTranslation, $request->user());
            }

            return $application->load(['content.translations', 'translations', 'downloads']);
        });

        return response()->json(['data' => $this->applicationData($application)], 201);
    }

    public function show(int $id): JsonResponse
    {
        $application = Application::query()
            ->whereHas('content', fn ($content) => $content->where('type', 'application'))
            ->with(['content.translations', 'translations', 'downloads'])
            ->findOrFail($id);

        return response()->json(['data' => $this->applicationData($application)]);
    }

    public function update(Request $request, int $id, ContentPublicationService $publication): JsonResponse
    {
        $application = Application::query()
            ->whereHas('content', fn ($content) => $content->where('type', 'application'))
            ->with(['content.translations', 'translations', 'downloads'])
            ->findOrFail($id);

        $data = $this->validatedData($request, false, $application);

        $application = DB::transaction(function () use ($application, $data, $request, $publication): Application {
            $content = $application->content;
            $contentTranslation = $content->translations()->where('locale', $data['locale'])->first();

            if (! $contentTranslation) {
                abort_unless(isset($data['title'], $data['slug']), 422, 'Title and slug are required to create a translation.');
                $contentTranslation = $content->translations()->create([
                    'locale' => $data['locale'],
                    'title' => $data['title'],
                    'slug' => $data['slug'],
                    'excerpt' => $data['excerpt'] ?? null,
                    'body' => $data['body'] ?? null,
                    'seo_title' => $data['seo_title'] ?? null,
                    'seo_description' => $data['seo_description'] ?? null,
                    'status' => 'draft',
                ]);
            } else {
                $contentTranslation->fill(collect($data)->only([
                    'title', 'slug', 'excerpt', 'body', 'seo_title', 'seo_description',
                ])->all())->save();
            }

            $application->fill($this->applicationAttributes($data))->save();

            $applicationTranslation = $application->translations()->where('locale', $data['locale'])->first();
            $translationAttributes = $this->translationAttributes($data, $application->getKey());
            if ($applicationTranslation) {
                $applicationTranslation->fill(collect($data)->only([
                    'description', 'prayer_text', 'privacy_policy', 'technical_info',
                ])->all())->save();
            } else {
                $application->translations()->create($translationAttributes);
            }

            if (array_key_exists('downloads', $data)) {
                $this->replaceDownloads($application, $data['downloads']);
            }

            if (($data['status'] ?? null) === 'published') {
                $publication->publish($contentTranslation->fresh(), $request->user());
            } elseif (($data['status'] ?? null) === 'draft') {
                $publication->unpublish($contentTranslation->fresh(), $request->user());
            }

            return $application->fresh()->load(['content.translations', 'translations', 'downloads']);
        });

        return response()->json(['data' => $this->applicationData($application)]);
    }

    public function destroy(int $id): JsonResponse
    {
        $application = Application::query()
            ->whereHas('content', fn ($content) => $content->where('type', 'application'))
            ->findOrFail($id);

        $application->content()->delete();

        return response()->json([], 204);
    }

    private function validatedData(Request $request, bool $creating, ?Application $application = null): array
    {
        $locale = $request->input('locale');
        $existingTranslation = $application?->content?->translations?->firstWhere('locale', $locale);
        $slugRule = Rule::unique('content_translations')->where('locale', $locale);
        if ($existingTranslation) {
            $slugRule->ignore($existingTranslation->getKey());
        }

        $rules = [
            'locale' => ['required', 'string', 'max:12'],
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'slug' => [$creating ? 'required' : 'sometimes', 'string', 'max:255', $slugRule],
            'excerpt' => ['sometimes', 'nullable', 'string'],
            'body' => ['sometimes', 'nullable', 'string'],
            'seo_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'seo_description' => ['sometimes', 'nullable', 'string'],
            'developer_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'version' => ['sometimes', 'nullable', 'string', 'max:80'],
            'package_identifier' => ['sometimes', 'nullable', 'string', 'max:255'],
            'platforms' => ['sometimes', 'nullable', 'array'],
            'platforms.*' => ['string', 'max:32'],
            'view_count' => ['sometimes', 'integer', 'min:0'],
            'installation_count' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'total_votes' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'average_rating' => ['sometimes', 'nullable', 'numeric', 'between:0,5'],
            'description' => ['sometimes', 'nullable', 'string'],
            'prayer_text' => ['sometimes', 'nullable', 'string'],
            'privacy_policy' => ['sometimes', 'nullable', 'string'],
            'technical_info' => ['sometimes', 'nullable', 'array'],
            'status' => ['sometimes', Rule::in(['draft', 'published'])],
            'downloads' => ['sometimes', 'array'],
            'downloads.*.store' => ['required_with:downloads', 'string', 'max:32'],
            'downloads.*.platform' => ['nullable', 'string', 'max:32'],
            'downloads.*.label' => ['nullable', 'string', 'max:120'],
            'downloads.*.url' => ['required_with:downloads', 'url', 'max:2048'],
            'downloads.*.position' => ['sometimes', 'integer', 'min:0'],
            'downloads.*.is_active' => ['sometimes', 'boolean'],
        ];

        return $request->validate($rules);
    }

    private function applicationAttributes(array $data): array
    {
        return collect($data)->only([
            'developer_name', 'version', 'package_identifier', 'platforms',
            'view_count', 'installation_count', 'total_votes', 'average_rating',
        ])->all();
    }

    private function translationAttributes(array $data, int $applicationId): array
    {
        return [
            'application_id' => $applicationId,
            'locale' => $data['locale'],
            'description' => $data['description'] ?? null,
            'prayer_text' => $data['prayer_text'] ?? null,
            'privacy_policy' => $data['privacy_policy'] ?? null,
            'technical_info' => $data['technical_info'] ?? null,
        ];
    }

    private function replaceDownloads(Application $application, array $downloads): void
    {
        $application->downloads()->delete();

        foreach ($downloads as $download) {
            $application->downloads()->create([
                'store' => $download['store'],
                'platform' => $download['platform'] ?? null,
                'label' => $download['label'] ?? null,
                'url' => $download['url'],
                'position' => $download['position'] ?? 0,
                'is_active' => $download['is_active'] ?? true,
            ]);
        }
    }

    private function applicationData(Application $application): array
    {
        return [
            'id' => $application->getKey(),
            'content_id' => $application->content_id,
            'author_id' => $application->content?->author_id,
            'translations' => $application->content?->translations?->map(fn (ContentTranslation $translation) => [
                'id' => $translation->getKey(),
                'locale' => $translation->locale,
                'title' => $translation->title,
                'slug' => $translation->slug,
                'excerpt' => $translation->excerpt,
                'body' => $translation->body,
                'status' => $translation->status,
                'published_at' => $translation->published_at?->toISOString(),
                'seo_title' => $translation->seo_title,
                'seo_description' => $translation->seo_description,
            ])->values() ?? [],
            'application_translations' => $application->translations->map(fn ($translation) => [
                'id' => $translation->getKey(),
                'locale' => $translation->locale,
                'description' => $translation->description,
                'prayer_text' => $translation->prayer_text,
                'privacy_policy' => $translation->privacy_policy,
                'technical_info' => $translation->technical_info,
            ])->values(),
            'developer_name' => $application->developer_name,
            'version' => $application->version,
            'package_identifier' => $application->package_identifier,
            'platforms' => $application->platforms,
            'view_count' => $application->view_count,
            'installation_count' => $application->installation_count,
            'total_votes' => $application->total_votes,
            'average_rating' => $application->average_rating,
            'downloads' => $application->downloads->map(fn ($download) => [
                'id' => $download->getKey(),
                'store' => $download->store,
                'platform' => $download->platform,
                'label' => $download->label,
                'url' => $download->url,
                'position' => $download->position,
                'is_active' => $download->is_active,
            ])->values(),
            'created_at' => $application->created_at?->toISOString(),
            'updated_at' => $application->updated_at?->toISOString(),
        ];
    }
}
