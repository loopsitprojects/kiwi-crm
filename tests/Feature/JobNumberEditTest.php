<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobNumberEditTest extends TestCase
{
    use RefreshDatabase;

    private User $itAdmin;
    private User $financeAdmin;
    private User $management;
    private Customer $customer;
    private Deal $deal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->itAdmin = User::factory()->create([
            'name' => 'IT Admin User',
            'email' => 'itadmin@ck.com',
            'role' => 'IT Admin',
        ]);

        $this->financeAdmin = User::factory()->create([
            'name' => 'Finance Admin User',
            'email' => 'finance@ck.com',
            'role' => 'Finance Admin',
        ]);

        $this->management = User::factory()->create([
            'name' => 'Management User',
            'email' => 'mgmt@ck.com',
            'role' => 'Management',
        ]);

        $this->customer = Customer::create([
            'name' => 'Acme Corp',
            'email' => 'acme@example.com',
            'brand' => 'Acme',
            'status' => 'active',
        ]);

        $this->deal = Deal::create([
            'title' => 'Brand Campaign 2026',
            'customer_id' => $this->customer->id,
            'user_id' => $this->itAdmin->id,
            'customer_name' => $this->customer->name,
            'revenue' => 150000,
            'contribution' => 100000,
            'currency' => 'LKR',
            'pipeline' => 'Sales Pipeline',
            'stage' => 'Working on pitch',
            'close_date' => '2026-12-31',
        ]);
    }

    public function test_it_admin_sees_job_number_edit_option_on_jobs_and_deals_pages(): void
    {
        $jobsResponse = $this->actingAs($this->itAdmin)->get(route('jobs.index'));
        $jobsResponse->assertOk();
        $jobsResponse->assertSee('openEditJobNumberModal', false);
        $jobsResponse->assertSee('IT Admin Only', false);

        $dealsResponse = $this->actingAs($this->itAdmin)->get(route('deals.index'));
        $dealsResponse->assertOk();
        $dealsResponse->assertSee('name="job_number"', false);
        $dealsResponse->assertSee('IT Admin Only', false);
    }

    public function test_non_it_admin_does_not_see_editable_job_number_controls(): void
    {
        foreach ([$this->financeAdmin, $this->management] as $user) {
            $jobsResponse = $this->actingAs($user)->get(route('jobs.index'));
            $jobsResponse->assertOk();
            $jobsResponse->assertDontSee('id="editJobNumberModal"', false);
            $jobsResponse->assertDontSee('Edit Job #', false);

            $dealsResponse = $this->actingAs($user)->get(route('deals.index'));
            $dealsResponse->assertOk();
            $dealsResponse->assertDontSee('name="job_number"', false);
        }
    }

    public function test_it_admin_can_update_job_number_from_jobs_endpoint(): void
    {
        $oldJobNumber = $this->deal->job_number;

        $response = $this->actingAs($this->itAdmin)->patch(
            route('jobs.update-job-number', $this->deal->id),
            ['job_number' => '  CK/2026/0999  ']
        );

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('deals', [
            'id' => $this->deal->id,
            'job_number' => 'CK/2026/0999',
        ]);

        $this->assertTrue(
            Activity::where('description', "Updated job number from {$oldJobNumber} to CK/2026/0999")->exists()
        );
    }

    public function test_non_it_admin_cannot_update_job_number_via_jobs_endpoint(): void
    {
        $originalJobNumber = $this->deal->job_number;

        foreach ([$this->financeAdmin, $this->management] as $user) {
            $response = $this->actingAs($user)->patch(
                route('jobs.update-job-number', $this->deal->id),
                ['job_number' => 'CK/2026/0888']
            );

            $response->assertForbidden();
        }

        $this->assertDatabaseHas('deals', [
            'id' => $this->deal->id,
            'job_number' => $originalJobNumber,
        ]);
    }

    public function test_job_number_must_be_unique_when_updated_by_it_admin(): void
    {
        $otherDeal = Deal::create([
            'title' => 'Another Campaign',
            'customer_id' => $this->customer->id,
            'user_id' => $this->itAdmin->id,
            'customer_name' => $this->customer->name,
            'revenue' => 90000,
            'contribution' => 50000,
            'currency' => 'LKR',
            'pipeline' => 'Sales Pipeline',
            'stage' => 'Pitched',
            'close_date' => '2026-12-31',
        ]);

        // Duplicate should fail validation
        $response = $this->actingAs($this->itAdmin)->patch(
            route('jobs.update-job-number', $this->deal->id),
            ['job_number' => $otherDeal->job_number]
        );
        $response->assertSessionHasErrors('job_number');

        // Saving the deal's own current job number should succeed
        $sameResponse = $this->actingAs($this->itAdmin)->patch(
            route('jobs.update-job-number', $this->deal->id),
            ['job_number' => $this->deal->job_number]
        );
        $sameResponse->assertRedirect();
        $sameResponse->assertSessionHasNoErrors();
    }

    public function test_it_admin_can_update_job_number_via_deal_update_and_others_cannot(): void
    {
        $basePayload = [
            'title' => $this->deal->title,
            'customer_id' => $this->customer->id,
            'pipeline' => $this->deal->pipeline,
            'stage' => $this->deal->stage,
            'revenue' => $this->deal->revenue,
            'contribution' => $this->deal->contribution,
            'currency' => $this->deal->currency,
            'close_date' => $this->deal->close_date,
        ];

        // Finance Admin attempting to overwrite job_number should be ignored
        $financeResp = $this->actingAs($this->financeAdmin)->put(
            route('deals.update', $this->deal->id),
            array_merge($basePayload, ['job_number' => 'CK/2026/7777'])
        );
        $financeResp->assertRedirect();
        $this->assertDatabaseHas('deals', [
            'id' => $this->deal->id,
            'job_number' => $this->deal->job_number,
        ]);

        // IT Admin updating job_number via deal update should succeed
        $itResp = $this->actingAs($this->itAdmin)->put(
            route('deals.update', $this->deal->id),
            array_merge($basePayload, ['job_number' => 'CK/2026/0555'])
        );
        $itResp->assertRedirect();
        $this->assertDatabaseHas('deals', [
            'id' => $this->deal->id,
            'job_number' => 'CK/2026/0555',
        ]);
    }
}
