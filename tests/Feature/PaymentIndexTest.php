<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PaymentIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_the_payments_page(): void
    {
        $this->get('/payments')->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_payments_page(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/payments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('payments/index')
                ->has('payments.data', 0));
    }
}
