<?php

namespace Tests\Feature\Filament;

use App\Enums\ProductImageFit;
use App\Filament\Pages\LocalSettings;
use App\Models\Setting;
use Livewire\Livewire;

class ProductImageFitSettingTest extends FilamentTestCase
{
    public function test_image_fit_defaults_to_contain_and_can_be_changed_next_to_the_card_style(): void
    {
        Livewire::test(LocalSettings::class)
            ->assertFormSet(['product_image_fit' => ProductImageFit::Contain])
            ->assertSee('Ajuste de la foto')
            ->assertSee('Encajar (se ve entera)')
            ->assertSee('Rellenar (recorta)')
            ->fillForm(['product_image_fit' => 'rellenar'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(ProductImageFit::Cover, Setting::current()->product_image_fit);
    }
}
