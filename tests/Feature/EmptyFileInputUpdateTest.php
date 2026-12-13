<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;
use Tests\TestCase;

class EmptyFileInputUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_can_be_created_without_uploading_images(): void
    {
        $response = $this->actingAs($this->admin())->call(
            'POST',
            route('admin.brands.store'),
            ['name' => 'New Brand', 'is_active' => '1'],
            [],
            [
                'logo' => $this->emptyUpload('logo'),
                'banner' => $this->emptyUpload('banner'),
            ]
        );

        $this->assertSaved($response, 'admin.brands.index');
        $this->assertDatabaseHas('brands', [
            'name' => 'New Brand',
            'logo' => null,
            'banner' => null,
        ]);
    }

    public function test_brand_update_without_a_new_logo_keeps_the_logo_and_saves_the_name(): void
    {
        $brand = Brand::create([
            'name' => 'Skycut',
            'slug' => 'skycut',
            'logo' => 'brands/logo.webp',
            'banner' => 'brands/banner.webp',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin())->call(
            'PUT',
            route('admin.brands.update', $brand),
            ['name' => 'Skycut India', 'is_active' => '1'],
            [],
            [
                'logo' => $this->emptyUpload('logo'),
                'banner' => $this->emptyUpload('banner'),
            ]
        );

        $this->assertSaved($response, 'admin.brands.index');
        $fresh = $brand->fresh();
        $this->assertSame('Skycut India', $fresh->name);
        $this->assertSame('brands/logo.webp', $fresh->logo);
        $this->assertSame('brands/banner.webp', $fresh->banner);
    }

    public function test_brand_update_replaces_only_the_file_that_was_selected(): void
    {
        Storage::fake('public');

        $brand = Brand::create([
            'name' => 'Skycut',
            'slug' => 'skycut',
            'logo' => 'brands/logo.webp',
            'banner' => 'brands/banner.webp',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin())->call(
            'PUT',
            route('admin.brands.update', $brand),
            ['name' => 'Skycut India', 'is_active' => '1'],
            [],
            [
                'logo' => UploadedFile::fake()->image('logo.jpg'),
                'banner' => $this->emptyUpload('banner'),
            ]
        );

        $this->assertSaved($response, 'admin.brands.index');
        $fresh = $brand->fresh();
        $this->assertNotSame('brands/logo.webp', $fresh->logo);
        $this->assertSame('brands/banner.webp', $fresh->banner);
        Storage::disk('public')->assertExists($fresh->logo);
    }

    public function test_category_update_without_a_new_image_keeps_the_image(): void
    {
        $category = Category::create([
            'name' => 'Plotters',
            'slug' => 'plotters',
            'image' => 'categories/plotters.webp',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin())->call(
            'PUT',
            route('admin.categories.update', $category),
            ['name' => 'Plotters Pro', 'is_active' => '1'],
            [],
            ['image' => $this->emptyUpload('image')]
        );

        $this->assertSaved($response, 'admin.categories.index');
        $fresh = $category->fresh();
        $this->assertSame('Plotters Pro', $fresh->name);
        $this->assertSame('categories/plotters.webp', $fresh->image);
    }

    public function test_banner_update_without_a_new_image_keeps_the_image(): void
    {
        $banner = Banner::create([
            'title' => 'Hero',
            'location' => 'homepage_hero',
            'image' => 'banners/hero.webp',
            'mobile_image' => 'banners/hero-mobile.webp',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin())->call(
            'PUT',
            route('admin.banners.update', $banner),
            [
                'title' => 'Hero Updated',
                'location' => 'homepage_hero',
                'is_active' => '1',
            ],
            [],
            [
                'image' => $this->emptyUpload('image'),
                'mobile_image' => $this->emptyUpload('mobile'),
            ]
        );

        $this->assertSaved($response, 'admin.banners.index');
        $fresh = $banner->fresh();
        $this->assertSame('Hero Updated', $fresh->title);
        $this->assertSame('banners/hero.webp', $fresh->image);
        $this->assertSame('banners/hero-mobile.webp', $fresh->mobile_image);
    }

    public function test_product_update_without_new_images_saves_other_fields(): void
    {
        $product = Product::create([
            'name' => 'Cutter',
            'slug' => 'cutter',
            'sku' => 'SKU-1',
            'price' => 100,
            'stock' => 4,
            'is_active' => true,
            'is_approved' => true,
        ]);

        $response = $this->actingAs($this->admin())->call(
            'PUT',
            route('admin.products.update', $product),
            [
                'name' => 'Cutter Pro',
                'sku' => 'SKU-1',
                'price' => '100',
                'stock' => '4',
                'is_active' => '1',
            ],
            [],
            ['images' => [$this->emptyUpload('images')]]
        );

        $this->assertSaved($response, 'admin.products.index');
        $this->assertSame('Cutter Pro', $product->fresh()->name);
        $this->assertSame(4, $product->fresh()->stock);
    }

    public function test_a_failed_upload_is_still_rejected(): void
    {
        $brand = Brand::create([
            'name' => 'Skycut',
            'slug' => 'skycut',
            'logo' => 'brands/logo.webp',
            'is_active' => true,
        ]);

        $failed = UploadedFile::createFromBase(
            new SymfonyUploadedFile('', 'logo.jpg', null, \UPLOAD_ERR_INI_SIZE, true),
            true
        );

        $response = $this->actingAs($this->admin())->call(
            'PUT',
            route('admin.brands.update', $brand),
            ['name' => 'Should Not Save', 'is_active' => '1'],
            [],
            ['logo' => $failed]
        );

        $response->assertSessionHasErrors('logo');
        $fresh = $brand->fresh();
        $this->assertSame('Skycut', $fresh->name);
        $this->assertSame('brands/logo.webp', $fresh->logo);
    }

    private function assertSaved($response, string $route): void
    {
        $response->assertRedirect(route($route));
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        Role::findOrCreate('admin', 'web');
        $admin->assignRole('admin');

        return $admin;
    }

    private function emptyUpload(string $name): UploadedFile
    {
        return UploadedFile::createFromBase(
            new SymfonyUploadedFile('', $name, null, \UPLOAD_ERR_NO_FILE, true),
            true
        );
    }
}
