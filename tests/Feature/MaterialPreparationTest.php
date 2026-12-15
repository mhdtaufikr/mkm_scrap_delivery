<?php

namespace Tests\Feature;

use App\Models\DeliveryDocument;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MaterialPreparationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        config(['workflow.initial_password' => 'Temporary#2026']);
        $this->seed(\Database\Seeders\OperationalAccountSeeder::class);
        $this->seed(\Database\Seeders\OperationalWorkflowSeeder::class);
    }

    private function loginAs(User $user): static
    {
        $this->withSession(['password_hash_web' => $user->getAuthPassword()]);
        return $this->actingAs($user);
    }

    private function materials(string $type = 'SCRAP'): array
    {
        return ['type' => $type, 'document_date' => '2026-12-15', 'submission_intent' => 'submit',
            'items' => [
                ['code' => 'A01', 'name' => 'Material A', 'quantity' => 2, 'unit' => 'pcs'],
                ['code' => 'B02', 'name' => 'Material B', 'quantity' => 3, 'unit' => 'kg'],
            ]];
    }

    private function completion(DeliveryDocument $doc): array
    {
        return ['type' => $doc->type, 'document_date' => '2026-12-15', 'inspection_version' => $doc->inspectionVersion(),
            'company' => 'Buyer Test', 'destination' => 'Jakarta', 'vehicle' => 'Truck', 'plate_number' => 'B 1234 PPC',
            'receiver_name' => 'Penerima Test', 'form_details' => ['loader_name' => 'Driver Test', 'net_weight' => 120],
            'submission_intent' => 'submit'];
    }

    public function test_fisty_prepares_one_document_and_ppc_completes_it_through_existing_approval_and_security(): void
    {
        $fisty = User::where('username', 'mkm02119')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $this->loginAs($fisty)->get(route('documents.create'))->assertOk()->assertSee('Input material SMB')->assertDontSee('name="company"', false);
        $this->post(route('documents.store'), $this->materials())->assertRedirect()->assertSessionHasNoErrors();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $number = $doc->number;
        $items = $doc->items;
        $this->assertSame('PPC_COMPLETION', $doc->status);
        $this->assertSame($fisty->id, $doc->created_by);
        $this->assertSame('', $doc->company);
        $this->assertNull($doc->gateCode());
        $this->assertFalse($doc->actionableBy($fisty));
        Notification::assertSentTo($ppc, \App\Notifications\DocumentUpdated::class);
        $this->get(route('documents.edit', $doc))->assertForbidden();
        $this->loginAs($ppc)->get(route('documents.index', ['queue' => 1]))->assertOk()->assertSee($number);
        $this->get(route('documents.edit', $doc))->assertOk()->assertSee('Material A')->assertSee('Material B')->assertSee('Nama penerima')->assertDontSee('data-add-goods', false);
        $this->put(route('documents.update', $doc), $this->completion($doc))->assertRedirect()->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame('SALES_APPROVAL', $doc->status);
        $this->assertSame($number, $doc->number);
        $this->assertSame($items, $doc->items);
        $this->assertSame($ppc->id, $doc->ppc_completed_by);
        $workflow = app(DocumentWorkflow::class);
        $workflow->transition($doc, $fisty, 'approve');
        $workflow->transition($doc, User::where('username', 'mkm01436')->firstOrFail(), 'approve');
        $doc->refresh();
        $this->assertSame('DRIVER_HANDOVER', $doc->status);
        $this->post(route('security.lookup'), ['security_code' => $doc->gateCode()])->assertRedirect();
        $this->post(route('security.approve', $doc), ['inspection_version' => $doc->inspectionVersion(),
            'security_name' => 'Security Actual', 'driver_name' => 'Driver Actual', 'goods_checked' => 1, 'vehicle_checked' => 1, 'documents_checked' => 1,
        ])->assertRedirect()->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame('COMPLETED', $doc->status);
        $this->assertSame('Penerima Test', $doc->receiver_name);
        $this->assertSame($items, $doc->items);
        $this->assertSame($number, $doc->number);
        $this->get(route('documents.print', [$doc, 'template' => 'delivery']))->assertOk()->assertSee('Penerima Test')->assertSee('Driver Actual');
    }

    public function test_procurement_material_draft_can_be_edited_by_owner_then_sent_as_a_whole(): void
    {
        $owner = User::factory()->create(['role' => 'PROC_STAFF']);
        $other = User::factory()->create(['role' => 'PROC_STAFF']);
        $data = $this->materials('DISPOSAL');
        $data['submission_intent'] = 'draft';
        $this->loginAs($owner)->post(route('documents.store'), $data)->assertRedirect()->assertSessionHasNoErrors();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $this->assertSame('MATERIAL_DRAFT', $doc->status);
        $this->assertNull($doc->ppcCode());
        $this->get(route('documents.edit', $doc))->assertOk();
        $this->loginAs($other)->put(route('documents.update', $doc), $data)->assertForbidden();
        $data['items'][0]['quantity'] = 5;
        $data['submission_intent'] = 'submit';
        $this->loginAs($owner)->put(route('documents.update', $doc), $data)->assertRedirect()->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame('PPC_COMPLETION', $doc->status);
        $this->assertEquals(5, $doc->items[0]['quantity']);
        $this->assertCount(2, $doc->items);
    }

    public function test_ppc_cannot_change_or_drop_materials_and_must_complete_required_information(): void
    {
        $this->loginAs(User::where('username', 'mkm02119')->firstOrFail())->post(route('documents.store'), $this->materials())->assertRedirect();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $data = $this->completion($doc);
        $data['items'] = [$doc->items[0]];
        $this->loginAs($ppc)->put(route('documents.update', $doc), $data)->assertSessionHasErrors('items');
        $data = $this->completion($doc);
        unset($data['receiver_name'], $data['form_details']['loader_name']);
        $this->put(route('documents.update', $doc), $data)->assertSessionHasErrors('receiver_name');
        $data['receiver_name'] = 'Recipient';
        $this->put(route('documents.update', $doc), $data)->assertSessionHasErrors('form_details.loader_name');
        $this->assertSame('PPC_COMPLETION', $doc->fresh()->status);
        $this->loginAs(User::factory()->create(['role' => 'VIEWER']))->get(route('documents.edit', $doc))->assertForbidden();
        $this->get(route('documents.create'))->assertForbidden();
        $this->loginAs(User::factory()->create(['role' => 'SALES', 'is_active' => false]));
        $this->assertFalse(auth()->user()->canPrepareMaterials());
    }

    public function test_disposal_requires_ppc_completion_before_weighing_and_retains_existing_weighing_flow(): void
    {
        $this->loginAs(User::where('username', 'mkm02119')->firstOrFail())->post(route('documents.store'), $this->materials('DISPOSAL'))->assertRedirect();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $this->loginAs($ppc)->post(route('ppc.weigh-authenticated', $doc), ['inspection_version' => $doc->inspectionVersion(), 'gross_weight' => 180])->assertStatus(409);
        $this->put(route('documents.update', $doc), $this->completion($doc))->assertRedirect()->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame('DRAFT', $doc->status);
        $this->assertNotNull($doc->ppcCode());
        $stale = $this->completion($doc);
        $this->put(route('documents.update', $doc), $this->completion($doc))->assertRedirect();
        $this->put(route('documents.update', $doc), $stale)->assertStatus(409);
        $doc->refresh();
        $this->post(route('ppc.lookup'), ['ppc_code' => $doc->ppcCode()])->assertRedirect();
        $this->post(route('ppc.weigh', $doc), ['inspection_version' => $doc->inspectionVersion(), 'gross_weight' => 180])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('SALES_APPROVAL', $doc->fresh()->status);
        $this->assertCount(2, $doc->fresh()->items);
    }

    public function test_returned_document_goes_back_to_ppc_and_materials_stay_locked(): void
    {
        $fisty = User::where('username', 'mkm02119')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $this->loginAs($fisty)->post(route('documents.store'), $this->materials())->assertRedirect();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $this->loginAs($ppc)->put(route('documents.update', $doc), $this->completion($doc))->assertRedirect();
        app(DocumentWorkflow::class)->transition($doc, $fisty, 'return', 'Data kendaraan perlu diperbaiki.');
        $doc->refresh();
        $this->assertSame('DRAFT', $doc->status);
        $this->assertFalse($doc->editableBy($fisty));
        $this->assertTrue($doc->editableBy($ppc));
        $this->get(route('documents.index', ['queue' => 1]))->assertOk()->assertSee($doc->number);
        $this->post(route('documents.transition', $doc), ['action' => 'submit', 'confirmed' => 1])->assertSessionHasErrors('action');
        $this->put(route('documents.update', $doc), $this->completion($doc))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('SALES_APPROVAL', $doc->fresh()->status);
    }
}
