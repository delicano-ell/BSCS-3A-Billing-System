<?php

namespace Tests\Feature;

use App\Http\Requests\DashboardRequest;
use App\Models\BillingPeriod;
use App\Rules\DashboardRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Redirector;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DashboardRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_or_existing_period_passes(): void
    {
        $period = $this->createPeriod();

        $this->assertTrue($this->passes(null));
        $this->assertTrue($this->passes((string) $period->id));
    }

    public function test_bad_period_values_fail(): void
    {
        $this->createPeriod();

        foreach (['<b>1</b>', 'abc', '1 OR 1=1', "1'; DROP TABLE bills;--", '0', '-5', '1.5', '999999', '99999999999999999999', ['1']] as $bad) {
            $this->assertFalse($this->passes($bad), 'Should fail for: '.json_encode($bad));
        }
    }

    public function test_the_request_trims_spaces_before_validating(): void
    {
        $period = $this->createPeriod();

        $request = $this->makeRequest(['period' => "  {$period->id}  "]);
        $request->validateResolved();

        $this->assertSame((string) $period->id, $request->validated('period'));
    }

    public function test_the_request_rejects_html_and_sends_the_user_back_to_the_dashboard(): void
    {
        $period = $this->createPeriod();

        try {
            $this->makeRequest(['period' => "<b>{$period->id}</b>"])->validateResolved();
            $this->fail('A period with HTML should not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('period', $exception->errors());
            $this->assertSame(route('dashboard'), $exception->redirectTo);
        }
    }

    public function test_the_request_rejects_a_period_that_does_not_exist(): void
    {
        $this->createPeriod();

        try {
            $this->makeRequest(['period' => '999999'])->validateResolved();
            $this->fail('An unknown period should not be accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame(['That billing period does not exist.'], $exception->errors()['period']);
        }
    }

    public function test_the_request_allows_an_empty_period(): void
    {
        $this->createPeriod();

        $request = $this->makeRequest(['period' => '   ']);
        $request->validateResolved();

        $this->assertNull($request->validated('period'));
    }

    private function passes(mixed $value): bool
    {
        return Validator::make(['period' => $value], ['period' => DashboardRules::periodMustExist()], DashboardRules::messages())->passes();
    }

    private function makeRequest(array $query): DashboardRequest
    {
        $request = DashboardRequest::create('/dashboard', 'GET', $query);
        $request->setContainer(app())->setRedirector(app(Redirector::class));

        return $request;
    }

    private function createPeriod(): BillingPeriod
    {
        return BillingPeriod::create([
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'due_date' => '2026-12-05',
        ]);
    }
}