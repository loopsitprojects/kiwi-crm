<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Estimate;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceCustomerTelephoneTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'role' => 'Super Admin',
        ]);

        Setting::set('company_phone', '011-9999999');
    }

    public function test_invoice_uses_only_customer_telephone_field(): void
    {
        $customer = Customer::create([
            'name' => 'Acme Corp',
            'email' => 'acme@example.com',
            'brand' => 'ACME',
            'telephone' => '011-2345678',
            'phone' => '077-0000001',
            'primary_contact_mobile' => '077-1111111',
            'primary_contact_office' => '011-8888888',
        ]);

        $estimate = Estimate::create([
            'customer_id' => $customer->id,
            'reference_number' => 'EST-TEL-001',
            'brand_name' => 'ACME',
            'currency' => 'LKR',
            'total_amount' => 50000,
            'status' => 'accepted',
            'date' => '2026-12-01',
        ]);

        $invoice = Invoice::create([
            'quotation_id' => $estimate->id,
            'customer_id' => $customer->id,
            'invoice_number' => '26DEC_KW_00001',
            'brand_name' => 'ACME',
            'date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'total_amount' => 50000,
            'status' => 'unpaid',
        ]);

        $response = $this->actingAs($this->user)->get(route('invoices.show', $invoice));

        $response->assertOk();
        $response->assertSee('011-2345678');
        $response->assertDontSee('077-0000001');
        $response->assertDontSee('077-1111111');
        $response->assertDontSee('011-8888888');
    }

    public function test_invoice_omits_purchaser_telephone_when_customer_telephone_is_empty(): void
    {
        $customer = Customer::create([
            'name' => 'No Tel Corp',
            'email' => 'notel@example.com',
            'brand' => 'NOTEL',
            'telephone' => null,
            'phone' => '077-0000002',
            'primary_contact_mobile' => '077-2222222',
            'primary_contact_office' => '011-7777777',
            'finance_contact_mobile' => '077-3333333',
            'finance_contact_office' => '011-6666666',
        ]);

        $estimate = Estimate::create([
            'customer_id' => $customer->id,
            'reference_number' => 'EST-TEL-002',
            'brand_name' => 'NOTEL',
            'currency' => 'LKR',
            'total_amount' => 50000,
            'status' => 'accepted',
            'date' => '2026-12-01',
        ]);

        $invoice = Invoice::create([
            'quotation_id' => $estimate->id,
            'customer_id' => $customer->id,
            'invoice_number' => '26DEC_KW_00002',
            'brand_name' => 'NOTEL',
            'date' => '2026-12-01',
            'due_date' => '2026-12-31',
            'total_amount' => 50000,
            'status' => 'unpaid',
        ]);

        $response = $this->actingAs($this->user)->get(route('invoices.show', $invoice));

        $response->assertOk();
        $response->assertDontSee('077-0000002');
        $response->assertDontSee('077-2222222');
        $response->assertDontSee('011-7777777');
        $response->assertDontSee('077-3333333');
        $response->assertDontSee('011-6666666');

        // Only Supplier's Telephone No should appear (once), not Purchaser's
        $this->assertSame(1, substr_count($response->getContent(), 'Telephone No:'));
    }
}
