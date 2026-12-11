<?php

namespace App\Imports;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithValidation;

class ProductsImport implements ToCollection, WithHeadingRow, WithValidation
{
    public int $created = 0;

    public int $updated = 0;

    public int $skipped = 0;

    public function collection(Collection $rows): void
    {
        foreach ($rows as $row) {
            $sku = trim((string) ($row['sku'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            if ($sku === '' || $name === '') {
                $this->skipped++;

                continue;
            }

            $brandId = null;
            if (! empty($row['brand'])) {
                $brandId = $this->findOrCreateByName(Brand::class, (string) $row['brand']);
            }

            $categoryId = null;
            if (! empty($row['category'])) {
                $categoryId = $this->findOrCreateByName(Category::class, (string) $row['category']);
            }

            $existing = Product::withTrashed()->where('sku', $sku)->first();

            $data = [
                'name' => $name,
                'slug' => $this->uniqueProductSlug(
                    $this->slugBase($row['slug'] ?? null, $name),
                    $existing?->id
                ),
                'product_code' => $row['product_code'] ?? null,
                'brand_id' => $brandId,
                'category_id' => $categoryId,
                'short_description' => $row['short_description'] ?? null,
                'price' => $this->num($row['price'] ?? null),
                'offer_price' => $this->num($row['offer_price'] ?? null),
                'stock' => (int) ($row['stock'] ?? 0),
                'hsn' => $row['hsn'] ?? null,
                'gst_rate' => $this->num($row['gst_rate'] ?? null),
                'weight' => $this->num($row['weight'] ?? null),
                'dimensions' => $row['dimensions'] ?? null,
                'meta_title' => $row['meta_title'] ?? null,
                'meta_description' => $row['meta_description'] ?? null,
                'is_featured' => $this->bool($row['is_featured'] ?? 0),
                'is_trending' => $this->bool($row['is_trending'] ?? 0),
                'is_new_arrival' => $this->bool($row['is_new_arrival'] ?? 0),
                'is_best_seller' => $this->bool($row['is_best_seller'] ?? 0),
                'is_active' => $this->bool($row['is_active'] ?? 1),
            ];

            if ($existing) {
                if ($existing->trashed()) {
                    $existing->restore();
                }
                $existing->update($data);
                $this->updated++;
            } else {
                $data['sku'] = $sku;
                Product::create($data);
                $this->created++;
            }
        }
    }

    public function rules(): array
    {
        return [
            '*.sku' => 'required',
            '*.name' => 'required',
        ];
    }

    protected function bool(mixed $value): bool
    {
        return in_array(strtolower((string) $value), ['1', 'true', 'yes', 'y'], true);
    }

    protected function num(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) $value;
    }

    /**
     * Soft-deleted rows still occupy the unique index, so a lookup that
     * ignores them lets create() and update() throw a query exception.
     */
    protected function uniqueProductSlug(string $base, ?int $ignoreId = null): string
    {
        $slug = $base;
        $suffix = 1;

        while (
            Product::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    protected function slugBase(mixed $slug, string $name): string
    {
        $base = Str::slug((string) (! empty($slug) ? $slug : $name));

        return $base !== '' ? $base : 'product';
    }

    /**
     * @param  class-string<Brand|Category>  $modelClass
     */
    protected function findOrCreateByName(string $modelClass, string $name): int
    {
        $base = Str::slug($name);
        if ($base === '') {
            $base = 'item';
        }

        $live = $modelClass::query()->where('slug', $base)->first();
        if ($live) {
            return $live->id;
        }

        $slug = $base;
        $suffix = 1;
        while ($modelClass::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $modelClass::create([
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
        ])->id;
    }
}
