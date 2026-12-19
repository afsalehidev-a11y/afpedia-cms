<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Admin;

use App\Models\ContentTranslation;
use App\Models\Menu;
use App\Models\MenuItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class MenuController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'locale' => ['sometimes', 'string', 'max:12'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Menu::query()->with(['items.contentTranslation'])->orderBy('name');
        if (isset($filters['locale'])) {
            $query->where('locale', $filters['locale']);
        }
        $menus = $query->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $menus->getCollection()->map(fn (Menu $menu) => $this->menuData($menu))->values(),
            'meta' => ['current_page' => $menus->currentPage(), 'last_page' => $menus->lastPage(), 'per_page' => $menus->perPage(), 'total' => $menus->total()],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $menu = DB::transaction(function () use ($data): Menu {
            $menu = Menu::query()->create(['name' => $data['name'], 'locale' => $data['locale']]);
            $this->syncItems($menu, $data['items'] ?? []);
            return $menu->fresh()->load(['items.contentTranslation']);
        });

        return response()->json(['data' => $this->menuData($menu)], 201);
    }

    public function publicShow(string $name, Request $request): JsonResponse
    {
        $locale = $request->validate(['locale' => ['required', 'string', 'max:12']])['locale'];
        $menu = Menu::query()->where('name', $name)->where('locale', $locale)
            ->with(['items.contentTranslation'])->firstOrFail();
        $eligible = $menu->items->filter(function (MenuItem $item): bool {
            return $item->content_translation_id === null
                || ($item->contentTranslation && $item->contentTranslation->status === 'published');
        })->keyBy(fn (MenuItem $item) => $item->getKey());
        $items = $eligible->filter(function (MenuItem $item) use ($eligible): bool {
            $parentId = $item->parent_id;
            while ($parentId !== null) {
                if (! $eligible->has($parentId)) {
                    return false;
                }
                $parentId = $eligible->get($parentId)->parent_id;
            }

            return true;
        })->values();

        return response()->json(['data' => [
            'name' => $menu->name,
            'locale' => $menu->locale,
            'items' => $items->map(fn (MenuItem $item) => [
                'id' => $item->getKey(), 'parent_id' => $item->parent_id,
                'label' => $item->label, 'url' => $item->url,
                'slug' => $item->contentTranslation?->slug, 'position' => $item->position,
            ])->values(),
        ]]);
    }

    public function show(int $id): JsonResponse
    {
        $menu = Menu::query()->with(['items.contentTranslation'])->findOrFail($id);
        return response()->json(['data' => $this->menuData($menu)]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $menu = Menu::query()->with('items')->findOrFail($id);
        $data = $this->validated($request, $menu);
        $menu = DB::transaction(function () use ($menu, $data): Menu {
            $menu->fill(collect($data)->only(['name', 'locale'])->all())->save();
            if (array_key_exists('items', $data)) {
                $this->syncItems($menu, $data['items']);
            }
            return $menu->fresh()->load(['items.contentTranslation']);
        });

        return response()->json(['data' => $this->menuData($menu)]);
    }

    public function destroy(int $id): JsonResponse
    {
        Menu::query()->findOrFail($id)->delete();
        return response()->json([], 204);
    }

    private function validated(Request $request, ?Menu $menu = null): array
    {
        $unique = Rule::unique('menus')->where('locale', $request->input('locale'));
        if ($menu) {
            $unique->ignore($menu->getKey());
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:160', $unique],
            'locale' => ['required', 'string', 'max:12'],
            'items' => ['sometimes', 'array', 'max:200'],
            'items.*.id' => ['sometimes', 'integer', 'distinct', 'exists:menu_items,id'],
            'items.*.label' => ['required_with:items', 'string', 'max:160'],
            'items.*.url' => ['nullable', 'string', 'max:2048'],
            'items.*.content_translation_id' => ['nullable', 'integer', 'exists:content_translations,id'],
            'items.*.parent_index' => ['nullable', 'integer', 'min:0'],
            'items.*.position' => ['sometimes', 'integer', 'min:0'],
        ]);
    }

    private function syncItems(Menu $menu, array $items): void
    {
        $existingIds = $menu->items()->pluck('id')->all();
        $providedIds = collect($items)->pluck('id')->filter()->map(fn ($id) => (int) $id)->all();
        if (array_diff($providedIds, $existingIds)) {
            throw ValidationException::withMessages(['items' => ['Menu items must belong to the menu being edited.']]);
        }

        $translations = collect($items)->pluck('content_translation_id')->filter()->unique();
        if ($translations->isNotEmpty()) {
            $valid = ContentTranslation::query()->whereIn('id', $translations)
                ->where('locale', $menu->locale)->count();
            if ($valid !== $translations->count()) {
                throw ValidationException::withMessages(['items' => ['Linked page translations must match the menu locale.']]);
            }
        }

        $saved = [];
        foreach ($items as $index => $item) {
            $record = isset($item['id'])
                ? MenuItem::query()->where('menu_id', $menu->getKey())->findOrFail($item['id'])
                : new MenuItem(['menu_id' => $menu->getKey()]);
            $record->fill([
                'label' => $item['label'],
                'url' => $item['url'] ?? null,
                'content_translation_id' => $item['content_translation_id'] ?? null,
                'position' => $item['position'] ?? $index,
                'parent_id' => null,
            ]);
            $record->save();
            $saved[$index] = $record;
        }

        foreach ($items as $index => $item) {
            if (isset($item['parent_index'])) {
                $parentIndex = (int) $item['parent_index'];
                if (! isset($saved[$parentIndex]) || $parentIndex === $index) {
                    throw ValidationException::withMessages(['items' => ['Invalid menu item parent reference.']]);
                }
                $saved[$index]->parent_id = $saved[$parentIndex]->getKey();
                $saved[$index]->save();
            }
        }

        $menu->items()->whereNotIn('id', collect($saved)->map(fn ($item) => $item->getKey())->all())->delete();
        $this->assertAcyclic($menu);
    }

    private function assertAcyclic(Menu $menu): void
    {
        $parents = $menu->items()->pluck('parent_id', 'id')->all();
        foreach (array_keys($parents) as $id) {
            $seen = [];
            $cursor = $id;
            while ($cursor !== null) {
                if (isset($seen[$cursor])) {
                    throw ValidationException::withMessages(['items' => ['Menu hierarchy cannot contain cycles.']]);
                }
                $seen[$cursor] = true;
                $cursor = $parents[$cursor] ?? null;
            }
        }
    }

    private function menuData(Menu $menu): array
    {
        return [
            'id' => $menu->getKey(),
            'name' => $menu->name,
            'locale' => $menu->locale,
            'items' => $menu->items->map(fn (MenuItem $item) => [
                'id' => $item->getKey(),
                'parent_id' => $item->parent_id,
                'label' => $item->label,
                'url' => $item->url,
                'content_translation_id' => $item->content_translation_id,
                'linked_page_title' => $item->contentTranslation?->title,
                'position' => $item->position,
            ])->values(),
        ];
    }
}
