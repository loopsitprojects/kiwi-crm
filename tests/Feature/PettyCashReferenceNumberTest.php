<?php

namespace Tests\Feature;

use App\Models\ExpenseCategory;
use App\Models\PettyCashRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PettyCashReferenceNumberTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private User $hod;
    private User $management;
    private User $financeAdmin;
    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();

        $this->management = User::factory()->create([
            'name' => 'Mgmt User',
            'email' => 'mgmt@ck.com',
            'role' => 'Management',
        ]);

        $this->hod = User::factory()->create([
            'name' => 'HOD User',
            'email' => 'hod@ck.com',
            'role' => 'HOD',
            'department' => 'Creative',
        ]);

        $this->staff = User::factory()->create([
            'name' => 'Staff User',
            'email' => 'staff@ck.com',
            'role' => 'Staff',
            'department' => 'Creative',
            'supervisor_id' => $this->hod->id,
        ]);

        $this->financeAdmin = User::factory()->create([
            'name' => 'Finance Admin',
            'email' => 'finance@ck.com',
            'role' => 'Finance Admin',
        ]);

        $this->category = ExpenseCategory::create([
            'name' => 'Transport',
            'status' => 'active',
        ]);
    }

    public function test_reference_number_is_null_until_finance_approves(): void
    {
        // 1. Staff submits request -> pending_hod, reference_number is null
        $response = $this->actingAs($this->staff)->post(route('petty-cash.store'), [
            'hod_id' => $this->hod->id,
            'items' => [
                [
                    'expense_category_id' => $this->category->id,
                    'amount' => 2500,
                    'description' => 'Client visit taxi',
                ],
            ],
        ]);
        $response->assertRedirect();

        $pc = PettyCashRequest::firstOrFail();
        $this->assertEquals('pending_hod', $pc->status);
        $this->assertNull($pc->reference_number);

        // 2. HOD approves -> pending_super_admin, reference_number is still null
        $this->actingAs($this->hod)->post(route('petty-cash.hodApprove', $pc))->assertRedirect();
        $pc->refresh();
        $this->assertEquals('pending_super_admin', $pc->status);
        $this->assertNull($pc->reference_number);

        // 3. Sent to Management -> pending_management, reference_number is still null
        $this->actingAs($this->financeAdmin)->post(route('petty-cash.sendToManagement', $pc), [
            'management_notes' => 'Review please',
        ])->assertRedirect();
        $pc->refresh();
        $this->assertEquals('pending_management', $pc->status);
        $this->assertNull($pc->reference_number);

        // 4. Management approves -> pending_super_admin, reference_number is still null
        $this->actingAs($this->management)->post(route('petty-cash.managementApprove', $pc))->assertRedirect();
        $pc->refresh();
        $this->assertEquals('pending_super_admin', $pc->status);
        $this->assertNull($pc->reference_number);

        // 5. Finance approves -> approved and generates PC-YYYY-0001
        $this->actingAs($this->financeAdmin)->post(route('petty-cash.adminApprove', $pc))->assertRedirect();
        $pc->refresh();
        $this->assertEquals('approved', $pc->status);
        $this->assertEquals('PC-' . now()->year . '-0001', $pc->reference_number);
    }

    public function test_rejected_requests_never_receive_reference_number_and_out_of_order_approvals_sequence_cleanly(): void
    {
        // Request 1 (will be approved second)
        $this->actingAs($this->staff)->post(route('petty-cash.store'), [
            'hod_id' => $this->hod->id,
            'items' => [['expense_category_id' => $this->category->id, 'amount' => 1000, 'description' => 'Req 1']],
        ]);
        $pc1 = PettyCashRequest::orderBy('id', 'asc')->firstOrFail();

        // Request 2 (HOD without supervisor -> goes straight to pending_super_admin, approved first)
        $this->actingAs($this->hod)->post(route('petty-cash.store'), [
            'items' => [['expense_category_id' => $this->category->id, 'amount' => 2000, 'description' => 'Req 2']],
        ]);
        $pc2 = PettyCashRequest::orderBy('id', 'desc')->firstOrFail();

        // Request 3 (will be rejected by Finance)
        $this->actingAs($this->hod)->post(route('petty-cash.store'), [
            'items' => [['expense_category_id' => $this->category->id, 'amount' => 3000, 'description' => 'Req 3']],
        ]);
        $pc3 = PettyCashRequest::orderBy('id', 'desc')->firstOrFail();

        // Reject Request 3 -> no reference number
        $this->actingAs($this->financeAdmin)->post(route('petty-cash.adminReject', $pc3), [
            'admin_rejection_note' => 'Not eligible',
        ])->assertRedirect();
        $pc3->refresh();
        $this->assertEquals('rejected_by_super_admin', $pc3->status);
        $this->assertNull($pc3->reference_number);

        // Approve Request 2 first -> gets 0001
        $this->actingAs($this->financeAdmin)->post(route('petty-cash.adminApprove', $pc2))->assertRedirect();
        $pc2->refresh();
        $this->assertEquals('PC-' . now()->year . '-0001', $pc2->reference_number);

        // Approve Request 1 second -> gets 0002 (not colliding with null or pc2)
        $this->actingAs($this->hod)->post(route('petty-cash.hodApprove', $pc1))->assertRedirect();
        $this->actingAs($this->financeAdmin)->post(route('petty-cash.adminApprove', $pc1))->assertRedirect();
        $pc1->refresh();
        $this->assertEquals('PC-' . now()->year . '-0002', $pc1->reference_number);
    }

    public function test_iou_request_gets_reference_number_only_when_finance_approves(): void
    {
        $dummySig = 'data:image/png;base64,' . base64_encode('fake-png-content');

        $this->actingAs($this->hod)->post(route('petty-cash.store'), [
            'is_iou' => 1,
            'items' => [['amount' => 5000, 'description' => 'Event advance']],
        ])->assertRedirect();

        $iou = PettyCashRequest::firstOrFail();
        $this->assertTrue($iou->isIOU());
        $this->assertNull($iou->reference_number);

        // View index while pending
        $indexResponse = $this->actingAs($this->financeAdmin)->get(route('petty-cash.index', ['scope' => 'approvals']));
        $indexResponse->assertOk();
        $indexResponse->assertSee('Pending');

        // Finance approves IOU -> generates PC-YYYY-0001
        $this->actingAs($this->financeAdmin)->post(route('petty-cash.adminApprove', $iou), [
            'signature' => $dummySig,
        ])->assertRedirect();

        $iou->refresh();
        $this->assertEquals('iou_issued', $iou->status);
        $this->assertEquals('PC-' . now()->year . '-0001', $iou->reference_number);
    }
}
