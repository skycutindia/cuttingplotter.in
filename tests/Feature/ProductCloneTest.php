<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSpecification;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductCloneTest extends TestCase
{
    use RefreshDatabase;

    public function test_cloning_twice_keeps_specs_and_images_without_colliding(): void
    {
        Storage::fake('public');

        $admin = User::factory()->create();
        Role::findOrCreate('super-admin');
        $admin->assignRole('super-admin');

        $product = Product::create([
            'name' => 'Skycut Vinyl Cutter',
            'slug' => 'skycut-vinyl-cutter',
            'sku' => 'SKY-24',
            'stock' => 4,
            'price' => 85000,
            'views' => 42,
            'is_active' => true,
        ]);

        ProductSpecification::create([
            'product_id' => $product->id,
            'group' => 'Technical',
            'label' => 'Cutting Width',
            'value' => '24 inches',
            'sort_order' => 0,
        ]);

        Storage::disk('public')->put('products/'.$product->id.'/photo.jpg', 'image-bytes');
        ProductImage::create([
            'product_id' => $product->id,
            'path' => 'products/'.$product->id.'/photo.jpg',
            'alt_text' => 'Cutter photo',
            'is_primary' => true,
            'sort_order' => 0,
        ]);

        $first = $this->actingAs($admin)
            ->post(route('admin.products.clone', $product->id));
        $second = $this->actingAs($admin)
            ->post(route('admin.products.clone', $product->id));

        $first->assertRedirect();
        $second->assertRedirect();

        $copies = Product::query()->where('id', '!=', $product->id)->orderBy('id')->get();
        $this->assertCount(2, $copies);
        $this->assertNotSame($copies[0]->slug, $copies[1]->slug);
        $this->assertNotSame($copies[0]->sku, $copies[1]->sku);

        foreach ($copies as $copy) {
            $this->assertSame('Skycut Vinyl Cutter (Copy)', $copy->name);
            $this->assertSame(0, $copy->views);
            $this->assertSame('24 inches', $copy->specifications()->first()->value);
            $this->assertTrue($copy->images()->first()->is_primary);
            Storage::disk('public')->assertExists($copy->images()->first()->path);
            $this->assertNotSame(
                'products/'.$product->id.'/photo.jpg',
                $copy->images()->first()->path
            );
        }

        $this->assertSame(42, $product->fresh()->views);
        $this->assertSame(1, $product->specifications()->count());
        Storage::disk('public')->assertExists('products/'.$product->id.'/photo.jpg');
    }

    public function test_clone_slug_avoids_a_soft_deleted_row(): void
    {
        $taken = Product::create([
            'name' => 'Skycut Vinyl Cutter (Copy)',
            'slug' => 'skycut-vinyl-cutter-copy',
            'sku' => 'SKY-24-copy',
            'stock' => 0,
        ]);
        $taken->delete();

        $product = Product::create([
            'name' => 'Skycut Vinyl Cutter',
            'slug' => 'skycut-vinyl-cutter',
            'sku' => 'SKY-24',
            'stock' => 1,
        ]);

        $clone = app(ProductService::class)->clone($product->id);

        $this->assertNotSame('skycut-vinyl-cutter-copy', $clone->slug);
        $this->assertNotSame('SKY-24-copy', $clone->sku);
        $this->assertNotNull(Product::withTrashed()->where('slug', $clone->slug)->where('id', $clone->id)->first());
    }

    public function test_clone_of_a_long_name_fits_the_column(): void
    {
        $name = str_repeat('A', 255);
        $product = Product::create([
            'name' => $name,
            'slug' => 'long-name-product',
            'sku' => str_repeat('S', 250),
            'stock' => 1,
        ]);

        $clone = app(ProductService::class)->clone($product->id);

        $this->assertLessThanOrEqual(255, mb_strlen($clone->name));
        $this->assertLessThanOrEqual(255, mb_strlen($clone->slug));
        $this->assertLessThanOrEqual(255, mb_strlen($clone->sku));
        $this->assertStringEndsWith(' (Copy)', $clone->name);
    }
}
