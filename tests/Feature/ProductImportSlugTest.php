<?php

namespace Tests\Feature;

use App\Imports\ProductsImport;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class ProductImportSlugTest extends TestCase
{
    use RefreshDatabase;

    public function test_import_creates_a_product_when_its_slug_belongs_to_a_soft_deleted_row(): void
    {
        $deleted = Product::create([
            'name' => 'Vinyl Cutter',
            'slug' => 'vinyl-cutter',
            'sku' => 'OLD-SKU',
        ]);
        $deleted->delete();

        $import = new ProductsImport;
        $import->collection(new Collection([
            $this->row('NEW-SKU', 'Vinyl Cutter', 'vinyl-cutter'),
        ]));

        $created = Product::where('sku', 'NEW-SKU')->first();

        $this->assertNotNull($created);
        $this->assertNotSame('vinyl-cutter', $created->slug);
        $this->assertSame(1, $import->created);
        $this->assertSame(0, $import->skipped);
    }

    public function test_import_updates_a_product_when_the_new_slug_is_taken_by_a_soft_deleted_row(): void
    {
        $keeper = Product::create([
            'name' => 'Alpha Cutter',
            'slug' => 'alpha-cutter',
            'sku' => 'KEEP-SKU',
        ]);

        $deleted = Product::create([
            'name' => 'Beta Cutter',
            'slug' => 'beta-cutter',
            'sku' => 'OLD-SKU',
        ]);
        $deleted->delete();

        $import = new ProductsImport;
        $import->collection(new Collection([
            $this->row('KEEP-SKU', 'Alpha Cutter', 'beta-cutter'),
        ]));

        $keeper->refresh();

        $this->assertNotSame('beta-cutter', $keeper->slug);
        $this->assertSame(1, $import->updated);
    }

    public function test_import_creates_a_brand_when_the_name_matches_a_soft_deleted_brand(): void
    {
        $brand = Brand::create([
            'name' => 'Skycut',
            'slug' => 'skycut',
            'is_active' => true,
        ]);
        $brand->delete();

        $import = new ProductsImport;
        $import->collection(new Collection([
            $this->row('BRAND-SKU', 'Desktop Cutter', 'desktop-cutter', 'Skycut'),
        ]));

        $product = Product::where('sku', 'BRAND-SKU')->first();

        $this->assertNotNull($product);
        $this->assertNotNull($product->brand_id);
        $this->assertNotSame($brand->id, $product->brand_id);
        $this->assertTrue(Brand::whereKey($product->brand_id)->where('is_active', true)->exists());
    }

    public function test_import_reuses_a_live_brand_and_suffixes_a_slug_taken_by_a_live_product(): void
    {
        $brand = Brand::create([
            'name' => 'Skycut',
            'slug' => 'skycut',
            'is_active' => true,
        ]);
        Product::create([
            'name' => 'Vinyl Cutter',
            'slug' => 'vinyl-cutter',
            'sku' => 'LIVE-SKU',
        ]);

        $import = new ProductsImport;
        $import->collection(new Collection([
            $this->row('NEW-SKU', 'Vinyl Cutter', 'vinyl-cutter', 'Skycut'),
        ]));

        $created = Product::where('sku', 'NEW-SKU')->first();

        $this->assertNotNull($created);
        $this->assertSame('vinyl-cutter-1', $created->slug);
        $this->assertSame($brand->id, $created->brand_id);
        $this->assertSame(1, Brand::count());
    }

    public function test_import_creates_a_category_when_the_name_matches_a_soft_deleted_category(): void
    {
        $category = Category::create([
            'name' => 'Cutting Plotters',
            'slug' => 'cutting-plotters',
            'is_active' => true,
        ]);
        $category->delete();

        $import = new ProductsImport;
        $import->collection(new Collection([
            $this->row('CAT-SKU', 'Plotter', 'plotter', null, 'Cutting Plotters'),
        ]));

        $product = Product::where('sku', 'CAT-SKU')->first();

        $this->assertNotNull($product);
        $this->assertNotNull($product->category_id);
        $this->assertNotSame($category->id, $product->category_id);
        $this->assertTrue(Category::whereKey($product->category_id)->exists());
    }

    /**
     * @return array<string, mixed>
     */
    protected function row(string $sku, string $name, string $slug, ?string $brand = null, ?string $category = null): array
    {
        return [
            'sku' => $sku,
            'name' => $name,
            'slug' => $slug,
            'brand' => $brand,
            'category' => $category,
            'product_code' => null,
            'short_description' => null,
            'price' => null,
            'offer_price' => null,
            'stock' => 0,
            'hsn' => null,
            'gst_rate' => null,
            'weight' => null,
            'dimensions' => null,
            'meta_title' => null,
            'meta_description' => null,
            'is_featured' => 0,
            'is_trending' => 0,
            'is_new_arrival' => 0,
            'is_best_seller' => 0,
            'is_active' => 1,
        ];
    }
}
