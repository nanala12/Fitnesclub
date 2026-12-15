<?php

namespace App\Actions\Cms;

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Models\PriceListCategory;
use App\Models\PriceListService;
use App\Models\User;
use App\Support\PlanPrice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ManagePriceList
{
    public function __construct(private RecordAudit $audit) {}

    /** @param array<string,mixed> $data */
    public function save(User $actor, string $type, ?int $id, array $data): PriceListCategory|PriceListService
    {
        $model = $this->model($type);
        Gate::forUser($actor)->authorize('manage', $model);

        return DB::transaction(function () use ($actor, $type, $id, $data, $model): PriceListCategory|PriceListService {
            DB::table('membership_catalog_states')->where('id', 1)->lockForUpdate()->sole();
            $item = $id === null ? new $model : $model::query()->lockForUpdate()->findOrFail($id);
            if ($id !== null && $item->revision !== $data['revision']) {
                throw ValidationException::withMessages(['revision' => 'Ta pozycja została zmieniona. Wczytaj aktualne dane i ponów edycję.']);
            }
            $values = ['name' => $data['name'], 'is_published' => $data['is_published']];
            $before = $item instanceof PriceListService ? ($id === null ? null : ['price_grosz' => $item->price_grosz]) : null;
            if ($type === 'category') {
                if ($id === null) {
                    // At the unsigned limit the new ID breaks the tie and sorts last.
                    $values['sort_order'] = min(4294967295, (int) PriceListCategory::max('sort_order') + 1);
                    $values['key'] = 'cat-'.strtolower((string) Str::ulid());
                }
            } else {
                $category = PriceListCategory::query()->where('key', $data['category'])->lockForUpdate()->first();
                if ($category === null) {
                    throw ValidationException::withMessages(['category' => 'Wybierz istniejącą kategorię cennika.']);
                }
                $price = PlanPrice::parse($data['price']);
                if ($price === null) {
                    throw ValidationException::withMessages(['price' => 'Wpisz poprawną cenę w złotych.']);
                }
                $values += ['sort_order' => (int) $data['sort_order'], 'category' => $category->key, 'price_grosz' => $price];
            }
            $item->forceFill($values);
            $changed = array_keys($item->getDirty());
            $item->forceFill(['revision' => $id === null ? 0 : $item->revision + 1])->save();
            $action = $type === 'category' ? ($id === null ? AuditAction::PriceCategoryCreated : AuditAction::PriceCategoryUpdated) : ($id === null ? AuditAction::PriceServiceCreated : AuditAction::PriceServiceUpdated);
            $this->audit->handle($action, $item->id, $actor, $before, $item instanceof PriceListService ? ['price_grosz' => $item->price_grosz] : null, ['changed_fields' => $changed]);

            return $item;
        }, 3);
    }

    public function moveCategory(User $actor, int $id, int $revision, string $direction): int
    {
        Gate::forUser($actor)->authorize('manage', PriceListCategory::class);

        return DB::transaction(function () use ($actor, $id, $revision, $direction): int {
            DB::table('membership_catalog_states')->where('id', 1)->lockForUpdate()->sole();
            $categories = PriceListCategory::query()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get();
            $position = $categories->search(fn (PriceListCategory $category): bool => $category->id === $id);
            abort_if($position === false, 404);
            if ($categories[$position]->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Kategoria została zmieniona. Wczytaj aktualne dane.']);
            }
            $target = $position + match ($direction) {
                'up' => -1, 'down' => 1,
                default => throw ValidationException::withMessages(['direction' => 'Wybierz kierunek przesunięcia.']),
            };
            if (! isset($categories[$target])) {
                throw ValidationException::withMessages(['direction' => 'Nie można przesunąć kategorii dalej w tym kierunku.']);
            }

            // Preserve manual positions unless ties would make the ID decide the order.
            $orders = $categories->pluck('sort_order');
            $counts = $orders->countBy();
            $hasTies = $counts[$orders[$position]] > 1 || $counts[$orders[$target]] > 1;
            $items = $categories->all();
            [$items[$position], $items[$target]] = [$items[$target], $items[$position]];
            foreach ($items as $index => $category) {
                $order = $hasTies ? $index + 1 : $orders[$index];
                if ($category->sort_order === $order && $index !== $position && $index !== $target) {
                    continue;
                }
                $category->forceFill(['sort_order' => $order, 'revision' => $category->revision + 1])->save();
                $this->audit->handle(AuditAction::PriceCategoryUpdated, $category->id, $actor, null, null, ['changed_fields' => ['sort_order']]);
            }

            return $target;
        }, 3);
    }

    public function visibility(User $actor, string $type, int $id, int $revision, bool $visible): void
    {
        $model = $this->model($type);
        Gate::forUser($actor)->authorize('manage', $model);
        DB::transaction(function () use ($actor, $type, $id, $revision, $visible, $model): void {
            DB::table('membership_catalog_states')->where('id', 1)->lockForUpdate()->sole();
            $item = $model::query()->lockForUpdate()->findOrFail($id);
            if ($item->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Ta pozycja została zmieniona. Wczytaj aktualne dane.']);
            }
            $item->forceFill(['is_published' => $visible, 'revision' => $item->revision + 1])->save();
            $this->audit->handle($type === 'category' ? AuditAction::PriceCategoryUpdated : AuditAction::PriceServiceUpdated, $id, $actor, null, null, ['changed_fields' => ['is_published']]);
        }, 3);
    }

    public function delete(User $actor, string $type, int $id, int $revision): void
    {
        $model = $this->model($type);
        Gate::forUser($actor)->authorize('manage', $model);
        DB::transaction(function () use ($actor, $type, $id, $revision, $model): void {
            DB::table('membership_catalog_states')->where('id', 1)->lockForUpdate()->sole();
            $item = $model::query()->lockForUpdate()->findOrFail($id);
            if ($item->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'Ta pozycja została zmieniona. Wczytaj aktualne dane.']);
            }
            if ($item instanceof PriceListCategory && ($item->key === 'gym' || $item->services()->exists() || $item->plans()->exists())) {
                throw ValidationException::withMessages(['item' => $item->key === 'gym' ? 'To domyślna kategoria karnetów. Możesz zmienić jej nazwę lub widoczność.' : 'Kategoria zawiera przypisane karnety lub usługi, także ukryte. Przenieś je do innej kategorii, usuń je albo ukryj kategorię.']);
            }
            $item->delete();
            $this->audit->handle($type === 'category' ? AuditAction::PriceCategoryDeleted : AuditAction::PriceServiceDeleted, $id, $actor, null, null);
        }, 3);
    }

    /** @return class-string<PriceListCategory|PriceListService> */
    private function model(string $type): string
    {
        return match ($type) {
            'category' => PriceListCategory::class, 'service' => PriceListService::class,
            default => throw new \InvalidArgumentException('Unknown price list item type.'),
        };
    }
}
