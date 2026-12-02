<?php

namespace Tests\Feature;

use App\Events\Pos\UpdateStarting;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** tpv-update avisa a las pantallas antes de parar la app. */
class UpdateAnnounceTest extends TestCase
{
    public function test_announces_the_update_to_every_screen(): void
    {
        Event::fake([UpdateStarting::class]);

        $this->artisan('tpv:avisar-actualizacion', ['version' => '1.3.0'])->assertSuccessful();

        Event::assertDispatched(UpdateStarting::class, fn (UpdateStarting $e) => $e->version === '1.3.0'
            && $e->broadcastAs() === 'update.starting' && $e->broadcastOn()->name === 'private-pos');
    }
}
