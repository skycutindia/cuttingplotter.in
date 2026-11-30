<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSpecification;
use App\Repositories\ProductRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductService
{
    public function __construct(protected ProductRepository $repository) {}

    public function create(array $data, array $images = [], array $specifications = []): Product
    {
        return DB::transaction(function () use ($data, $images, $specifications) {
            if (empty($data['slug'])) {
                $data['slug'] = Str::slug($data['name']);
            }

            $product = $this->repository->create($data);
            $this->syncImages($product, $images);
            $this->syncSpecifications($product, $specifications);

            return $product->load(['brand', 'category', 'images', 'specifications']);
        });
    }

    public function update(int $id, array $data, array $images = [], array $specifications = []): Product
    {
        return DB::transaction(function () use ($id, $data, $images, $specifications) {
            $product = $this->repository->update($id, $data);

            if (! empty($images)) {
                $this->syncImages($product, $images);
            }

            if (! empty($specifications)) {
                $product->specifications()->delete();
                $this->syncSpecifications($product, $specifications);
            }

            return $product->load(['brand', 'category', 'images', 'specifications']);
        });
    }

    public function clone(int $id): Product
    {
        return DB::transaction(function () use ($id) {
            $original = $this->repository->find($id);

            if (! $original) {
                abort(404);
            }

            $original->load(['specifications', 'images']);

            $data = $original->only((new Product)->getFillable());
            $data['name'] = $this->limitedCopyName($original->name);
            $data['views'] = 0;

            $clone = null;

            for ($attempt = 0; $attempt < 5; $attempt++) {
                $data['slug'] = $this->uniqueColumn('slug', Str::slug($data['name']) ?: 'product');
                $data['sku'] = $this->uniqueColumn('sku', $original->sku.'-copy');

                try {
                    $clone = $this->repository->create($data);
                    break;
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt === 4) {
                        throw $e;
                    }
                }
            }

            if (! $clone instanceof Product) {
                abort(500, 'Unable to clone product.');
            }

            foreach ($original->specifications as $spec) {
                $clone->specifications()->create([
                    'group' => $spec->group,
                    'label' => $spec->label,
                    'value' => $spec->value,
                    'sort_order' => $spec->sort_order,
                ]);
            }

            foreach ($original->images as $image) {
                $this->duplicateImage($image, $clone);
            }

            return $clone->fresh(['brand', 'category', 'images', 'specifications']);
        });
    }

    protected function limitedCopyName(string $name): string
    {
        $suffix = ' (Copy)';

        return mb_substr($name, 0, 255 - mb_strlen($suffix)).$suffix;
    }

    protected function uniqueColumn(string $column, string $base): string
    {
        $base = trim($base);
        if ($base === '') {
            $base = $column === 'sku' ? 'sku' : 'product';
        }

        $base = mb_substr($base, 0, 200);
        $candidate = $base;
        $i = 1;

        while (Product::withTrashed()->where($column, $candidate)->exists()) {
            $suffix = '-'.$i;
            $candidate = mb_substr($base, 0, 255 - mb_strlen($suffix)).$suffix;
            $i++;
        }

        return $candidate;
    }

    protected function duplicateImage(ProductImage $image, Product $clone): void
    {
        $disk = Storage::disk('public');

        if (! $disk->exists($image->path)) {
            return;
        }

        $extension = pathinfo($image->path, PATHINFO_EXTENSION);
        $filename = Str::uuid()->toString().($extension !== '' ? '.'.$extension : '');
        $newPath = 'products/'.$clone->id.'/'.$filename;
        $disk->copy($image->path, $newPath);

        $clone->images()->create([
            'path' => $newPath,
            'alt_text' => $image->alt_text,
            'is_primary' => $image->is_primary,
            'sort_order' => $image->sort_order,
        ]);
    }

    protected function syncImages(Product $product, array $images): void
    {
        foreach ($images as $index => $image) {
            if ($image instanceof UploadedFile) {
                $path = $image->store('products/'.$product->id, 'public');
                ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $path,
                    'is_primary' => $index === 0,
                    'sort_order' => $index,
                ]);
            }
        }
    }

    protected function syncSpecifications(Product $product, array $specifications): void
    {
        foreach ($specifications as $index => $spec) {
            if (! empty($spec['label']) && ! empty($spec['value'])) {
                ProductSpecification::create([
                    'product_id' => $product->id,
                    'group' => $spec['group'] ?? null,
                    'label' => $spec['label'],
                    'value' => $spec['value'],
                    'sort_order' => $index,
                ]);
            }
        }
    }
}
