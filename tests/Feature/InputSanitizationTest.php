<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class InputSanitizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_html_and_control_characters_are_removed_from_search_on_every_list(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $search = '<b>safe</b>'."\0\x01".'   search';
        $urlSearch = urlencode($search);

        foreach ([
            ['/payments', 'payments/index', 'payments'],
            ['/bills', 'bills/index', 'bills'],
            ['/users', 'users/index', 'users'],
            ['/meter-readings', 'meter-readings/index', 'readings'],
        ] as [$path, $component, $prop]) {
            $this->get($path.'?search='.$urlSearch)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component($component)
                    ->where('search', 'safe search')
                    ->has($prop.'.data'));
        }
    }
}
