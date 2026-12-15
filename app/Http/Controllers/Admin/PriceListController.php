<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Cms\ManagePriceList;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PriceListRequest;
use App\Models\PriceListCategory;
use App\Models\PriceListService;
use App\Support\PlanPrice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PriceListController extends Controller
{
    private const int CATEGORIES_PER_PAGE = 20;

    public function index(Request $request): Response
    {
        Gate::authorize('manage', PriceListCategory::class);
        $filters = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'category_page' => ['sometimes', 'integer', 'min:1'],
            'sekcja' => ['sometimes', Rule::in(['kategorie', 'uslugi'])]]);

        return Inertia::render('admin/pricing/Index', [
            'section' => $filters['sekcja'] ?? 'kategorie',
            'categories' => PriceListCategory::query()->withCount(['plans', 'services',
                'plans as visible_plans_count' => fn ($query) => $query->where('is_active', true)->where('is_public', true),
                'services as visible_services_count' => fn ($query) => $query->where('is_published', true),
            ])->orderBy('sort_order')->orderBy('id')->paginate(self::CATEGORIES_PER_PAGE, ['*'], 'category_page')->appends($filters)->through(fn (PriceListCategory $item): array => $this->present($item)),
            'services' => PriceListService::query()->with('priceCategory')->orderBy('sort_order')->orderBy('id')->paginate(20)->appends($filters)->through(fn (PriceListService $item): array => $this->present($item)),
        ]);
    }

    public function create(string $type): Response
    {
        Gate::authorize('manage', PriceListCategory::class);

        return $this->form($type, null);
    }

    public function edit(string $type, int $item): Response
    {
        Gate::authorize('manage', PriceListCategory::class);
        $model = match ($type) {
            'kategorie' => PriceListCategory::class, default => PriceListService::class
        };
        $record = $model::findOrFail($item);

        return $this->form($type, $record);
    }

    public function store(PriceListRequest $request, string $type, ManagePriceList $action): RedirectResponse
    {
        return $this->save($request, $type, null, $action);
    }

    public function update(PriceListRequest $request, string $type, int $item, ManagePriceList $action): RedirectResponse
    {
        return $this->save($request, $type, $item, $action);
    }

    public function move(PriceListRequest $request, int $item, ManagePriceList $action): RedirectResponse
    {
        $position = $action->moveCategory($request->user(), $item, $request->integer('revision'), $request->validated('direction'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Zmieniono kolejność kategorii.']);

        return $this->indexRedirect('kategorie', ['category_page' => intdiv($position, self::CATEGORIES_PER_PAGE) + 1]);
    }

    public function visibility(PriceListRequest $request, string $type, int $item, ManagePriceList $action): RedirectResponse
    {
        $action->visibility($request->user(), $type === 'kategorie' ? 'category' : 'service', $item, $request->integer('revision'), $request->boolean('is_published'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Widoczność pozycji cennika została zmieniona.']);

        return $this->indexRedirect($type, $request->safe()->only(['page', 'category_page']));
    }

    public function destroy(PriceListRequest $request, string $type, int $item, ManagePriceList $action): RedirectResponse
    {
        $action->delete($request->user(), match ($type) {
            'kategorie' => 'category', default => 'service'
        }, $item, $request->integer('revision'));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pozycja cennika została usunięta.']);

        return $this->indexRedirect($type);
    }

    private function save(PriceListRequest $request, string $type, ?int $id, ManagePriceList $action): RedirectResponse
    {
        $action->save($request->user(), match ($type) {
            'kategorie' => 'category', default => 'service'
        }, $id, [...$request->validated(), 'is_published' => $request->boolean('is_published'), 'revision' => $request->integer('revision')]);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Zmiany cennika zostały zapisane.']);

        return $this->indexRedirect($type);
    }

    /** @param array<string, mixed> $pages */
    private function indexRedirect(string $type, array $pages = []): RedirectResponse
    {
        return to_route('admin.pricing.index', $type === 'uslugi' ? [...$pages, 'sekcja' => $type] : $pages);
    }

    private function form(string $type, PriceListCategory|PriceListService|null $item): Response
    {
        return Inertia::render('admin/pricing/Form', ['type' => $type, 'item' => $item === null ? null : $this->present($item), 'categories' => PriceListCategory::options()]);
    }

    /** @return array<string,mixed> */
    private function present(PriceListCategory|PriceListService $item): array
    {
        $data = ['id' => $item->id, 'name' => $item->name, 'is_published' => $item->is_published, 'sort_order' => $item->sort_order, 'revision' => $item->revision];
        if ($item instanceof PriceListCategory) {
            return [...$data, 'key' => $item->key,
                'plansCount' => (int) $item->getAttribute('plans_count'), 'servicesCount' => (int) $item->getAttribute('services_count'),
                'visibleItemsCount' => $item->is_published ? (int) $item->getAttribute('visible_plans_count') + (int) $item->getAttribute('visible_services_count') : 0,
            ];
        }

        return [...$data, 'category' => $item->category, 'categoryLabel' => $item->priceCategory?->name, 'categoryPublished' => $item->priceCategory->is_published ?? false,
            'price' => PlanPrice::decimal($item->price_grosz), 'priceLabel' => PlanPrice::label($item->price_grosz)];
    }
}
