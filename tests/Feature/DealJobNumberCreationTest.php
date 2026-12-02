<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Deal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DealJobNumberCreationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
    }

    /**
     * Test Eloquent model creation auto-generates job_number for the 5 target stages.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('targetStagesProvider')]
    public function test_creating_deal_in_target_stage_generates_job_number(string $stage): void
    {
        $user = User::factory()->create();
        $customer = Customer::create([
            'name' => 'Acme Corp',
            'company_name' => 'Acme Corp',
            'brand' => 'Acme',
            'email' => 'contact@acme.com',
            'phone' => '1234567890',
            'status' => 'active'
        ]);

        $deal = Deal::create([
            'title' => "Deal in {$stage}",
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'customer_name' => $customer->name,
            'revenue' => 100000,
            'contribution' => 80000,
            'currency' => 'LKR',
            'pipeline' => 'Sales Pipeline',
            'stage' => $stage,
            'close_date' => now()->toDateString(),
        ]);

        $year = date('Y');
        $idPad = str_pad($deal->id, 4, '0', STR_PAD_LEFT);
        $expectedJobNumber = "CK/{$year}/{$idPad}";

        $this->assertNotNull($deal->job_number);
        $this->assertEquals($expectedJobNumber, $deal->job_number);

        // Verify in database
        $this->assertDatabaseHas('deals', [
            'id' => $deal->id,
            'job_number' => $expectedJobNumber,
        ]);
    }

    /**
     * Test Eloquent model creation does NOT generate job_number for non-target stages.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('nonTargetStagesProvider')]
    public function test_creating_deal_in_non_target_stage_does_not_generate_job_number(string $stage): void
    {
        $user = User::factory()->create();
        $customer = Customer::create([
            'name' => 'Acme Corp',
            'company_name' => 'Acme Corp',
            'brand' => 'Acme',
            'email' => 'contact@acme.com',
            'phone' => '1234567890',
            'status' => 'active'
        ]);

        $deal = Deal::create([
            'title' => "Deal in {$stage}",
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'customer_name' => $customer->name,
            'revenue' => 100000,
            'contribution' => 80000,
            'currency' => 'LKR',
            'pipeline' => 'Sales Pipeline',
            'stage' => $stage,
            'close_date' => now()->toDateString(),
        ]);

        $this->assertNull($deal->job_number);
        $this->assertDatabaseHas('deals', [
            'id' => $deal->id,
            'job_number' => null,
        ]);
    }

    /**
     * Test HTTP store action auto-generates job_number when creating deal through DealController.
     */
    public function test_deal_controller_store_generates_job_number_for_target_stages(): void
    {
        $user = User::factory()->create([
            'role' => 'Manager',
            'department' => 'Creative'
        ]);

        $customer = Customer::create([
            'name' => 'Test Brand Co',
            'company_name' => 'Test Brand Co',
            'brand' => 'Test Brand',
            'email' => 'test@brand.com',
            'phone' => '0771234567',
            'status' => 'active'
        ]);

        $targetStages = ['Working on pitch', 'Pitched', 'Objection handling', 'Finalizing terms', 'Closed Won'];

        foreach ($targetStages as $index => $stage) {
            $response = $this->actingAs($user)->post(route('deals.store'), [
                'title' => "Pipeline Deal {$index} - {$stage}",
                'customer_id' => $customer->id,
                'pipeline' => 'Sales Pipeline',
                'stage' => $stage,
                'revenue' => 50000,
                'contribution' => 40000,
                'currency' => 'LKR',
                'close_date' => now()->addDays(30)->toDateString(),
                'priority' => 'Medium',
                'type' => 'New Business',
            ]);

            $response->assertSessionHas('success');

            $deal = Deal::where('title', "Pipeline Deal {$index} - {$stage}")->first();
            $this->assertNotNull($deal);

            $year = date('Y');
            $idPad = str_pad($deal->id, 4, '0', STR_PAD_LEFT);
            $expectedJobNumber = "CK/{$year}/{$idPad}";

            $this->assertEquals($expectedJobNumber, $deal->job_number);
        }
    }

    /**
     * Test HTTP store action does NOT generate job_number for non-target stages.
     */
    public function test_deal_controller_store_does_not_generate_job_number_for_non_target_stages(): void
    {
        $user = User::factory()->create([
            'role' => 'Manager',
            'department' => 'Creative'
        ]);

        $customer = Customer::create([
            'name' => 'Non Target Customer',
            'company_name' => 'Non Target Customer',
            'brand' => 'Non Target',
            'email' => 'nontarget@brand.com',
            'phone' => '0771234568',
            'status' => 'active'
        ]);

        $nonTargetStages = ['Planned to Meet', 'Introductory meeting', 'Brief Stage', 'Rejected'];

        foreach ($nonTargetStages as $index => $stage) {
            $payload = [
                'title' => "Non Target Deal {$index} - {$stage}",
                'customer_id' => $customer->id,
                'pipeline' => 'Sales Pipeline',
                'stage' => $stage,
                'revenue' => 25000,
                'contribution' => 20000,
                'currency' => 'LKR',
                'close_date' => now()->addDays(14)->toDateString(),
                'priority' => 'Low',
                'type' => 'New Business',
            ];

            if ($stage === 'Rejected') {
                $payload['rejection_reason'] = 'Client budget constraints';
            }

            $response = $this->actingAs($user)->post(route('deals.store'), $payload);

            $response->assertSessionHas('success');

            $deal = Deal::where('title', "Non Target Deal {$index} - {$stage}")->first();
            $this->assertNotNull($deal);
            $this->assertNull($deal->job_number);
        }
    }

    public static function targetStagesProvider(): array
    {
        return [
            ['Working on pitch'],
            ['Pitched'],
            ['Objection handling'],
            ['Finalizing terms'],
            ['Closed Won'],
        ];
    }

    public static function nonTargetStagesProvider(): array
    {
        return [
            ['Planned to Meet'],
            ['Introductory meeting'],
            ['Brief Stage'],
            ['Rejected'],
        ];
    }

    public function test_jobs_index_filters_by_job_number(): void
    {
        $admin = User::factory()->create(['role' => 'Finance Admin']);
        $customer = Customer::create([
            'name' => 'Acme Corp',
            'email' => 'acme@test.com',
            'phone' => '1234567890',
            'status' => 'active'
        ]);

        $deal1 = Deal::create([
            'title' => 'Project Alpha',
            'customer_id' => $customer->id,
            'user_id' => $admin->id,
            'revenue' => 50000,
            'pipeline' => 'Sales Pipeline',
            'stage' => 'Closed Won',
            'job_number' => 'CK/2026/0651',
            'close_date' => now()->toDateString(),
        ]);

        $deal2 = Deal::create([
            'title' => 'Project Beta',
            'customer_id' => $customer->id,
            'user_id' => $admin->id,
            'revenue' => 70000,
            'pipeline' => 'Sales Pipeline',
            'stage' => 'Closed Won',
            'job_number' => 'CK/2026/0652',
            'close_date' => now()->toDateString(),
        ]);

        // Search for partial job number 0652
        $response = $this->actingAs($admin)->get(route('jobs.index', ['job_number' => '0652']));
        $response->assertStatus(200);
        $response->assertSee('CK/2026/0652');
        $response->assertSee('Project Beta');
        $response->assertDontSee('CK/2026/0651');

        // Search for full job number CK/2026/0651
        $response2 = $this->actingAs($admin)->get(route('jobs.index', ['job_number' => 'CK/2026/0651']));
        $response2->assertStatus(200);
        $response2->assertSee('CK/2026/0651');
        $response2->assertSee('Project Alpha');
        $response2->assertDontSee('CK/2026/0652');
    }

    /**
     * Test that the year segment updates automatically when the current year changes.
     */
    public function test_job_number_updates_year_automatically(): void
    {
        $user = User::factory()->create();
        $customer = Customer::create([
            'name' => 'Future Corp',
            'company_name' => 'Future Corp',
            'brand' => 'Future',
            'email' => 'future@corp.com',
            'phone' => '1234567890',
            'status' => 'active'
        ]);

        $this->travelTo(\Carbon\Carbon::create(2027, 1, 15, 10, 0, 0, config('app.timezone')));

        try {
            $deal = Deal::create([
                'title' => 'New Year Deal',
                'customer_id' => $customer->id,
                'user_id' => $user->id,
                'customer_name' => $customer->name,
                'revenue' => 100000,
                'contribution' => 80000,
                'currency' => 'LKR',
                'pipeline' => 'Sales Pipeline',
                'stage' => 'Working on pitch',
                'close_date' => now()->toDateString(),
            ]);

            $idPad = str_pad($deal->id, 4, '0', STR_PAD_LEFT);
            $this->assertEquals("CK/2027/{$idPad}", $deal->job_number);
        } finally {
            $this->travelBack();
        }
    }
}
