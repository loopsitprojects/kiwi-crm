<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Estimate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EstimateStatusDropdownTest extends TestCase
{
    use RefreshDatabase;

    private User $itAdmin;
    private User $financeAdmin;
    private User $management;
    private Estimate $estimate;

    protected function setUp(): void
    {
        parent::setUp();

        $this->itAdmin = User::factory()->create([
            'name' => 'IT Admin',
            'email' => 'itadmin@ck.com',
            'role' => 'IT Admin',
        ]);

        $this->financeAdmin = User::factory()->create([
            'name' => 'Finance Admin',
            'email' => 'finance@ck.com',
            'role' => 'Finance Admin',
        ]);

        $this->management = User::factory()->create([
            'name' => 'Management',
            'email' => 'mgmt@ck.com',
            'role' => 'Management',
        ]);

        $customer = Customer::create([
            'name' => 'Acme Corp',
            'email' => 'acme@example.com',
            'brand' => 'Acme',
            'status' => 'active',
        ]);

        $this->estimate = Estimate::create([
            'customer_id' => $customer->id,
            'user_id' => $this->itAdmin->id,
            'reference_number' => 'EST/2026/0001',
            'brand_name' => 'Acme',
            'date' => '2026-12-02',
            'total_amount' => 100000,
            'status' => 'draft',
            'currency' => 'LKR',
        ]);
    }

    public function test_only_it_admin_sees_invoiced_option_in_estimate_dropdown(): void
    {
        $itResponse = $this->actingAs($this->itAdmin)->get(route('estimates.index'));
        $itResponse->assertOk();
        $itResponse->assertSee('value="invoiced"', false);

        foreach ([$this->financeAdmin, $this->management] as $user) {
            $response = $this->actingAs($user)->get(route('estimates.index'));
            $response->assertOk();
            $response->assertDontSee('value="invoiced"', false);
        }
    }

    public function test_only_it_admin_can_manually_set_estimate_status_to_invoiced(): void
    {
        foreach ([$this->financeAdmin, $this->management] as $user) {
            $resp = $this->actingAs($user)->post(route('estimates.updateStatus', $this->estimate), [
                'status' => 'invoiced',
            ]);
            $resp->assertSessionHasErrors('status');
            $this->assertDatabaseHas('quotations', [
                'id' => $this->estimate->id,
                'status' => 'draft',
            ]);
        }

        $itResp = $this->actingAs($this->itAdmin)->post(route('estimates.updateStatus', $this->estimate), [
            'status' => 'invoiced',
        ]);
        $itResp->assertRedirect(route('invoices.invoiced'));
        $this->assertDatabaseHas('quotations', [
            'id' => $this->estimate->id,
            'status' => 'invoiced',
        ]);
    }
}
