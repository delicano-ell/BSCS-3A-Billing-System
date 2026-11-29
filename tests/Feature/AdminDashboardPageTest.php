<?php

namespace Tests\Feature;

use App\Models\BillingPeriod;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDashboardPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_the_admin_dashboard_with_only_admin_data(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('dashboard/admin')
                ->has('periods')
                ->has('selected_period_id')
                ->has('summary')
                ->has('overdue')
                ->has('top_overdue_customers')
                ->has('collections_by_user')
                ->has('payment_methods')
                ->has('needs_attention')
                ->has('charts')
                ->has('charts.billed_vs_collected')
                ->has('charts.consumption_by_type')
                ->missing('my_collections_today')
                ->missing('bills_to_collect')
                ->missing('my_recent_payments'));
    }

    public function test_staff_never_receive_admin_data_even_with_a_period_in_the_url(): void
    {
        $period = $this->createPeriod();
        $this->actingAs(User::factory()->create());

        foreach (['dashboard', 'dashboard?period='.$period->id] as $path) {
            $this->get('/'.$path)
                ->assertOk()
                ->assertInertia(fn ($page) => $page
                    ->component('dashboard/staff')
                    ->missing('periods')
                    ->missing('summary')
                    ->missing('overdue')
                    ->missing('top_overdue_customers')
                    ->missing('collections_by_user')
                    ->missing('payment_methods')
                    ->missing('needs_attention')
                    ->missing('charts'));
        }
    }

    public function test_admin_can_choose_a_billing_period(): void
    {
        $oldPeriod = $this->createPeriod('2026-09-01', '2026-09-30', '2026-10-05');
        $this->createPeriod('2026-11-01', '2026-11-30', '2026-12-05');
        $this->actingAs(User::factory()->admin()->create());

        $this->get(route('dashboard', ['period' => $oldPeriod->id]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('dashboard/admin')
                ->where('selected_period_id', $oldPeriod->id));
    }

    public function test_a_bad_period_sends_the_admin_back_to_the_dashboard_with_an_error(): void
    {
        $this->createPeriod();
        $this->actingAs(User::factory()->admin()->create());

        foreach (['<b>1</b>', 'abc', '999999', '0', '1 OR 1=1'] as $bad) {
            $this->get(route('dashboard', ['period' => $bad]))
                ->assertRedirect(route('dashboard'))
                ->assertSessionHasErrors('period');
        }
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('dashboard', ['period' => 1]))->assertRedirect(route('login'));
    }

    private function createPeriod(string $start = '2026-11-01', string $end = '2026-11-30', string $due = '2026-12-05'): BillingPeriod
    {
        return BillingPeriod::create([
            'period_start' => $start,
            'period_end' => $end,
            'due_date' => $due,
        ]);
    }
}