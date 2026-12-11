<?php

namespace Tests\Feature\Catalog;

use App\Enums\ProductCardStyle;
use App\Enums\ProductImageFit;
use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Catalog\ProductDuplicator;
use App\Services\Catalog\ProductImage;
use App\Services\Pos\CatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed();
    }

    /** Foto apaisada con degradado y algo de detalle, como la de un móvil. */
    private function photo(int $w = 1600, int $h = 1000, string $name = 'foto.jpg'): UploadedFile
    {
        $img = imagecreatetruecolor($w, $h);
        for ($x = 0; $x < $w; $x += 4) {
            imagefilledrectangle($img, $x, 0, $x + 3, $h, imagecolorallocate($img, (int) (255 * $x / $w), 120, 255 - (int) (255 * $x / $w)));
        }
        for ($i = 0; $i < 400; $i++) {
            imagefilledellipse($img, random_int(0, $w), random_int(0, $h), 40, 40, imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        $path = tempnam(sys_get_temp_dir(), 'foto');
        imagejpeg($img, $path, 90);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public function test_upload_is_cropped_square_webp_of_400_px_and_the_original_is_not_kept(): void
    {
        $path = app(ProductImage::class)->store($this->photo());

        $this->assertStringStartsWith('productos/', $path);
        $this->assertStringEndsWith('.webp', $path);
        $bytes = Storage::disk('public')->get($path);
        [$w, $h, $type] = getimagesizefromstring($bytes);
        $this->assertSame([400, 400, IMAGETYPE_WEBP], [$w, $h, $type]);
        $this->assertLessThanOrEqual(ProductImage::TARGET_BYTES, strlen($bytes));
        // Solo queda el WebP: la original no se guarda.
        $this->assertSame([$path], Storage::disk('public')->allFiles());
    }

    public function test_small_images_are_not_enlarged_and_non_images_are_rejected(): void
    {
        $path = app(ProductImage::class)->store($this->photo(300, 200));
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($path));
        $this->assertSame([200, 200], [$w, $h]);

        $this->expectExceptionMessage('no es una imagen válida');
        app(ProductImage::class)->store(UploadedFile::fake()->createWithContent('carta.pdf', '%PDF-1.4 nada'));
    }

    public function test_changing_or_removing_the_photo_deletes_the_old_file(): void
    {
        $images = app(ProductImage::class);
        $product = Product::query()->firstOrFail();
        $first = $images->store($this->photo());
        $product->update(['image_path' => $first]);

        $second = $images->store($this->photo());
        $product->update(['image_path' => $second]);
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $product->update(['image_path' => null]);
        Storage::disk('public')->assertMissing($second);
    }

    public function test_trash_keeps_the_photo_and_force_delete_removes_it(): void
    {
        $product = Product::factory()->create(['image_path' => app(ProductImage::class)->store($this->photo())]);

        $product->delete(); // a la papelera: se puede restaurar con su foto
        Storage::disk('public')->assertExists($product->image_path);

        $product->forceDelete();
        Storage::disk('public')->assertMissing($product->image_path);
    }

    public function test_duplicate_gets_its_own_copy_of_the_photo(): void
    {
        $product = Product::factory()->create(['image_path' => app(ProductImage::class)->store($this->photo())]);

        $copy = app(ProductDuplicator::class)->duplicate($product);

        $this->assertNotNull($copy->image_path);
        $this->assertNotSame($product->image_path, $copy->image_path);
        $copy->forceDelete();
        Storage::disk('public')->assertExists($product->image_path);
    }

    public function test_catalog_sends_relative_image_url_and_display_settings(): void
    {
        $product = Product::query()->where('is_active', true)->firstOrFail();
        $product->update(['image_path' => app(ProductImage::class)->store($this->photo())]);
        Setting::current()->update(['product_card_style' => ProductCardStyle::ImageTop, 'product_images_mobile' => true]);

        $data = app(CatalogService::class)->get()['data'];

        // Relativa: vale en la caja (localhost) y en los móviles por IP, sin internet.
        $this->assertSame('/storage/'.$product->image_path, collect($data['products'])->firstWhere('id', $product->id)['image']);
        $this->assertSame(['card_style' => 'foto_arriba', 'images_mobile' => true, 'image_fit' => 'contain'], $data['display']);
        $this->assertFalse(collect($data['products'])->firstWhere('id', $product->id)['image_from_library']);
    }

    public function test_library_photos_are_flagged_and_the_fit_of_own_photos_is_a_setting(): void
    {
        $product = Product::query()->where('is_active', true)->firstOrFail();
        $product->update(['image_path' => app(ProductImage::class)->store($this->photo()), 'image_library_id' => 'cana']);
        $other = Product::query()->where('is_active', true)->whereKeyNot($product->id)->firstOrFail();
        $other->update(['image_library_id' => 'cerveza']); // sin archivo: no es una foto de la biblioteca
        Setting::current()->update(['product_image_fit' => ProductImageFit::Cover]);

        $data = app(CatalogService::class)->get()['data'];

        $this->assertSame('cover', $data['display']['image_fit']);
        $this->assertTrue(collect($data['products'])->firstWhere('id', $product->id)['image_from_library']);
        $this->assertFalse(collect($data['products'])->firstWhere('id', $other->id)['image_from_library']);
    }

    public function test_display_defaults_to_text_only_and_changing_it_refreshes_the_catalog(): void
    {
        $before = app(CatalogService::class)->get();
        $this->assertSame(['card_style' => 'solo_texto', 'images_mobile' => false, 'image_fit' => 'contain'], $before['data']['display']);

        Setting::current()->update(['product_card_style' => ProductCardStyle::ImageBackground]);
        app()->terminate(); // CatalogService::touched() invalida al terminar la petición

        $this->assertSame('foto_fondo', app(CatalogService::class)->get()['data']['display']['card_style']);
    }

    public function test_photo_can_be_uploaded_from_admin(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        $product = Product::query()->firstOrFail();

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm(['image_path' => UploadedFile::fake()->createWithContent('foto.jpg', file_get_contents($this->photo()->getRealPath()))])
            ->call('save')
            ->assertHasNoFormErrors();

        $path = $product->refresh()->image_path;
        $this->assertMatchesRegularExpression('#^productos/[0-9a-f-]{36}\.webp$#', $path);
        Storage::disk('public')->assertExists($path);
    }
}
