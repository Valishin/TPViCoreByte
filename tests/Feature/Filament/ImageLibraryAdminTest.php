<?php

namespace Tests\Feature\Filament;

use App\Enums\ProductType;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Schemas\ProductImageFields;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\ImageLibrary;
use App\Services\Catalog\LibraryImageAssigner;
use App\Services\Catalog\ProductImage;
use Filament\Actions\Testing\TestAction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** Biblioteca de imágenes: construcción, validación, selector de la ficha y asignación masiva. */
class ImageLibraryAdminTest extends FilamentTestCase
{
    private string $dir;

    private string $source;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->dir = sys_get_temp_dir().'/biblioteca-'.uniqid();
        $this->source = $this->dir.'-originales';
        File::ensureDirectoryExists($this->source);
        config(['tpv.image_library' => $this->dir]);
        $this->app->forgetInstance(ImageLibrary::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory($this->source);
        parent::tearDown();
    }

    /** Foto «generada» con algo de detalle (para que el WebP no salga casi vacío). */
    private function original(string $id, int $w = 1024, int $h = 1024): void
    {
        $img = imagecreatetruecolor($w, $h);
        mt_srand(crc32($id));
        for ($i = 0; $i < 600; $i++) {
            imagefilledellipse($img, mt_rand(0, $w), mt_rand(0, $h), 60, 60, imagecolorallocate($img, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
        imagepng($img, "{$this->source}/{$id}.png");
    }

    /** Biblioteca con calamares, bravas y caña (y el resto de la lista sin foto). */
    private function buildLibrary(): void
    {
        foreach (['calamares-romana', 'patatas-bravas', 'cana'] as $id) {
            $this->original($id);
        }
        $this->artisan('tpv:image-library:build', ['--source' => $this->source])->assertSuccessful();
        $this->app->forgetInstance(ImageLibrary::class);
    }

    public function test_build_converts_the_originals_and_writes_the_catalog(): void
    {
        $this->buildLibrary();

        $catalog = json_decode(File::get("{$this->dir}/catalog.json"), true);
        $this->assertEqualsCanonicalizing(['calamares-romana', 'patatas-bravas', 'cana'], array_column($catalog['entries'], 'id'));
        $calamares = collect($catalog['entries'])->firstWhere('id', 'calamares-romana');
        $this->assertSame(['calamares-romana.webp', 'Calamares a la romana', 'tapas'], [$calamares['file'], $calamares['name'], $calamares['category']]);
        $this->assertContains('calamars', $calamares['keywords']);
        foreach ($catalog['entries'] as $entry) {
            [$w, $h, $type] = getimagesize("{$this->dir}/images/{$entry['file']}");
            $this->assertSame([400, 400, IMAGETYPE_WEBP], [$w, $h, $type]);
            $this->assertLessThanOrEqual(ProductImage::TARGET_BYTES, filesize("{$this->dir}/images/{$entry['file']}"));
        }

        // Sin --source, rehace el catálogo con las que ya están (p. ej. tras cambiar palabras clave).
        $this->artisan('tpv:image-library:build')->assertSuccessful();
        $this->assertCount(3, json_decode(File::get("{$this->dir}/catalog.json"), true)['entries']);
    }

    public function test_check_reports_missing_files_orphans_duplicates_and_bad_sizes(): void
    {
        $this->buildLibrary();
        $catalog = json_decode(File::get("{$this->dir}/catalog.json"), true);
        $catalog['entries'][] = $catalog['entries'][0];                         // id repetido
        $catalog['entries'][] = ['id' => 'tortilla-patatas', 'file' => 'tortilla-patatas.webp', 'name' => 'Tortilla', 'category' => 'tapas', 'keywords' => ['tortilla']];
        File::put("{$this->dir}/catalog.json", json_encode($catalog));
        File::put("{$this->dir}/images/sobrante.webp", File::get("{$this->dir}/images/cana.webp"));
        $small = imagecreatetruecolor(200, 200);
        imagewebp($small, "{$this->dir}/images/patatas-bravas.webp");

        Artisan::call('tpv:image-library:check');
        $output = Artisan::output();

        $this->assertStringContainsString('Id repetido: '.$catalog['entries'][0]['id'], $output);
        $this->assertStringContainsString('tortilla-patatas: falta el archivo', $output);
        $this->assertStringContainsString('Imagen sin entrada en el catálogo: images/sobrante.webp', $output);
        $this->assertStringContainsString('patatas-bravas: mide 200×200', $output);
        $this->assertSame(1, Artisan::call('tpv:image-library:check'));
    }

    public function test_new_product_gets_the_photo_proposed_by_its_name_and_it_is_copied_on_create(): void
    {
        $this->buildLibrary();
        $category = Category::factory()->create(['name' => 'Tapas']);

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Calamares', 'category_id' => $category->id])
            ->assertSchemaStateSet(['image_library_id' => 'calamares-romana', 'image_library_auto' => true])
            ->fillForm(['type' => ProductType::Simple->value, 'price' => '8,50', 'vat_rate' => 1000])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('name', 'Calamares')->firstOrFail();
        $this->assertSame('calamares-romana', $product->image_library_id);
        Storage::disk('public')->assertExists($product->image_path);
        $this->assertStringStartsWith('productos/', $product->image_path);
        // Es una copia: si la biblioteca cambia o la quita en una actualización, la carta no cambia.
        File::delete("{$this->dir}/images/calamares-romana.webp");
        Storage::disk('public')->assertExists($product->image_path);
    }

    public function test_vague_names_get_no_proposal_and_a_removed_proposal_is_not_saved(): void
    {
        $this->buildLibrary();
        $category = Category::factory()->create();

        Livewire::test(CreateProduct::class)
            ->fillForm(['name' => 'Especial de la casa', 'category_id' => $category->id])
            ->assertSchemaStateSet(['image_library_id' => null])
            ->fillForm(['name' => 'Bravas'])
            ->assertSchemaStateSet(['image_library_id' => 'patatas-bravas'])
            ->callAction(TestAction::make('dropLibraryImage')->schemaComponent('image-library', 'form'))
            ->assertSchemaStateSet(['image_library_id' => null])
            ->fillForm(['type' => ProductType::Simple->value, 'price' => '4', 'vat_rate' => 1000])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(Product::where('name', 'Bravas')->value('image_path'));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_choosing_from_the_library_replaces_the_photo_and_an_own_upload_replaces_the_library_one(): void
    {
        $this->buildLibrary();
        $product = Product::factory()->create(['name' => 'Caña']);
        $old = app(ProductImage::class)->storeCopyOf("{$this->dir}/images/patatas-bravas.webp");
        $product->update(['image_path' => $old]);

        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->callAction(TestAction::make('pickLibraryImage')->schemaComponent('image-library', 'form'), ['library_id' => 'cana'])
            ->assertSchemaStateSet(['image_library_id' => 'cana'])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('cana', $product->image_library_id);
        $this->assertNotSame($old, $product->image_path);
        Storage::disk('public')->assertExists($product->image_path);
        Storage::disk('public')->assertMissing($old);           // la anterior se borra

        $img = imagecreatetruecolor(600, 600);
        ob_start();
        imagejpeg($img);
        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->fillForm(['image_path' => UploadedFile::fake()->createWithContent('mia.jpg', (string) ob_get_clean())])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($product->refresh()->image_library_id);
    }

    public function test_picker_suggests_by_the_product_name_and_lists_the_whole_library(): void
    {
        $this->buildLibrary();

        $data = ProductImageFields::pickerData('Calamars a la romana', null);

        $this->assertSame('calamares-romana', $data['suggested'][0]['id']);
        $this->assertSame('/admin/biblioteca-imagenes/calamares-romana.webp', $data['suggested'][0]['url']);
        $this->assertCount(3, $data['items']);
        $this->assertSame(['tapas' => 'Tapas y raciones', 'cervezas' => 'Cervezas'], $data['categories']);
        // El buscador encuentra por palabra clave, en plural y en catalán.
        $this->assertStringContainsString('calamars', collect($data['items'])->firstWhere('id', 'calamares-romana')['haystack']);

        $product = Product::factory()->create(['name' => 'Calamares']);
        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->assertSee('Seleccionar imagen')
            ->mountAction(TestAction::make('pickLibraryImage')->schemaComponent('image-library', 'form'))
            ->assertActionMounted(TestAction::make('pickLibraryImage')->schemaComponent('image-library', 'form'));
    }

    public function test_bulk_assignment_proposes_images_and_applies_only_the_checked_ones(): void
    {
        $this->buildLibrary();
        $bravas = Product::factory()->create(['name' => 'Patatas bravas']);
        $cana = Product::factory()->create(['name' => 'Caña']);
        $vague = Product::factory()->create(['name' => 'Especial de la casa']);
        $withPhoto = Product::factory()->create(['name' => 'Calamares', 'image_path' => 'productos/propia.webp']);

        $before = app(LibraryImageAssigner::class)->proposals();
        $this->assertEqualsCanonicalizing([$bravas->id, $cana->id], array_map(fn ($p) => $p['product']->id, $before['proposals']));
        $this->assertSame('cana', collect($before['proposals'])->firstWhere('product.id', $cana->id)['entry']['id']);

        Livewire::test(ListProducts::class)
            ->callAction('assignLibraryImages', ['products' => [$bravas->id]])
            ->assertHasNoFormErrors();

        // La que se desmarcó sigue propuesta para la próxima vez.
        $left = app(LibraryImageAssigner::class)->proposals();
        $this->assertSame([$cana->id], array_map(fn ($p) => $p['product']->id, $left['proposals']));
        $this->assertSame(1, $left['without']);
        $this->assertSame('patatas-bravas', $bravas->refresh()->image_library_id);
        Storage::disk('public')->assertExists($bravas->image_path);
        $this->assertNull($cana->refresh()->image_path);             // desmarcada
        $this->assertNull($vague->refresh()->image_path);            // sin propuesta clara
        $this->assertSame('productos/propia.webp', $withPhoto->refresh()->image_path);
    }

    public function test_library_buttons_are_hidden_while_the_library_is_empty(): void
    {
        $product = Product::factory()->create();

        Livewire::test(ListProducts::class)->assertActionHidden('assignLibraryImages');
        Livewire::test(EditProduct::class, ['record' => $product->id])
            ->assertDontSee('Seleccionar imagen');
    }

    public function test_library_thumbnails_need_an_admin_session(): void
    {
        $this->buildLibrary();

        $this->get('/admin/biblioteca-imagenes/cana.webp')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get('/admin/biblioteca-imagenes/no-existe.webp')->assertNotFound();
        auth()->logout();
        $this->get('/admin/biblioteca-imagenes/cana.webp')->assertForbidden();
    }
}
