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

    private function materials(string $type = 'DISPOSAL'): array
    {
        return ['type' => $type, 'submission_intent' => 'submit', 'pr_number' => 'PR-2026-001',
            'goods_name' => "OP No: CS-215\nMc Name: Finish grinding Machine",
            'destruction_date' => '2026-12-20', 'time' => '11.00 WIB - selesai',
            'buyer' => 'PT NIB', 'place' => 'MKM 2', 'note' => 'destroy_weigh'];
    }

    private function completion(DeliveryDocument $doc): array
    {
        return ['type' => $doc->type, 'document_date' => '2026-12-15', 'inspection_version' => $doc->inspectionVersion(),
            'company' => 'Buyer Test', 'destination' => 'Jakarta', 'vehicle' => 'Truck', 'plate_number' => 'B 1234 PPC',
            'receiver_name' => 'Penerima Test', 'form_details' => ['loader_name' => 'Driver Test', 'net_weight' => 120],
            'items' => [['name' => $doc->items[0]['name'], 'quantity' => 2, 'unit' => 'pcs']],
            'submission_intent' => 'submit'];
    }

    public function test_disposal_items_remain_separate_through_ppc_completion_and_printing(): void
    {
        $fisty = User::where('username', 'mkm02119')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $data = $this->materials();
        unset($data['goods_name']);
        $data['items'] = [['name'=>'MC830280FMTM YOKE (SOZAI)'], ['name'=>'MB293012FJBI YOKE (SOZAI)']];
        $this->loginAs($fisty)->get(route('documents.create'))->assertOk()->assertSee('Tambah barang')->assertSee('items[0][name]', false);
        $this->post(route('documents.store'), $data)->assertSessionHasNoErrors();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $this->assertSame($data['items'], $doc->items);
        $this->assertSame($data['items'], $doc->disposalRequest()['items']);
        $this->loginAs($ppc)->get(route('documents.edit', $doc))->assertOk()->assertSee('items[1][name]', false);
        $completion = $this->completion($doc);
        $completion['items'] = array_map(fn ($item) => [...$item, 'quantity'=>2, 'unit'=>'pcs'], $data['items']);
        $changed = $completion;
        $changed['items'][1]['name'] = 'Barang pengganti';
        $this->put(route('documents.update', $doc), $changed)->assertSessionHasErrors('items');
        $this->put(route('documents.update', $doc), $completion)->assertSessionHasNoErrors();
        $this->assertCount(2, $doc->fresh()->items);
        $this->get(route('documents.print', [$doc, 'template'=>'smb']))->assertOk()->assertSee('MB293012FJBI YOKE (SOZAI)');
    }

    public function test_legacy_numbered_disposal_splits_without_mutating_source_or_distributing_saved_quantities(): void
    {
        $fisty = User::where('username', 'mkm02119')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $data = $this->materials();
        $data['goods_name'] = "DISPOSAL ASSET SEPT'26\n1.MC830280FMTM YOKE (SOZAI) 2.MB293012FJBI YOKE (SOZAI)\n2.ME527667C FLANGE,T/M COMPANION (SOZAI)\n37.2504A009A BUSHING\n38.ASSY LINE PART";
        $this->loginAs($fisty)->post(route('documents.store'), $data)->assertSessionHasNoErrors();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        // Reproduce the previous storage format with one combined item.
        $doc->update(['items'=>[['name'=>$data['goods_name'], 'quantity'=>'', 'unit'=>null]]]);
        $this->assertCount(5, $doc->materialItems());
        $this->assertSame('ME527667C FLANGE,T/M COMPANION (SOZAI)', $doc->materialItems()[2]['name']);
        $this->assertSame($data['goods_name'], $doc->disposalRequest()['goods_name']);
        $this->assertSame('2504A009A BUSHING', $doc->materialItems()[3]['name']);
        $this->loginAs($ppc)->get(route('documents.edit', $doc))->assertOk()->assertSee('items[4][name]', false)->assertSee('5 item dari pengajuan.');
        $this->get(route('documents.print', [$doc, 'template'=>'smb']))->assertOk()->assertSee('ME527667C FLANGE,T/M COMPANION (SOZAI)')->assertDontSee("DISPOSAL ASSET SEPT'26");
        $doc->update(['items'=>[['name'=>$data['goods_name'], 'quantity'=>7, 'unit'=>'pcs']]]);
        $this->assertCount(1, $doc->materialItems());
        $this->assertSame([['name'=>"OP No: CS-215\nMc Name: Finish grinding Machine"]], \App\Services\DisposalItems::fromRequest(['goods_name'=>"OP No: CS-215\nMc Name: Finish grinding Machine"]));
    }

    public function test_fisty_prepares_one_document_and_ppc_completes_it_through_existing_approval_and_security(): void
    {
        $fisty = User::where('username', 'mkm02119')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $this->loginAs($fisty)->get(route('documents.create'))->assertOk()->assertSee('Pengajuan Disposal')->assertSee('No. PR')->assertDontSee('name="items[0][quantity]"', false)->assertDontSee('name="company"', false);
        $this->post(route('documents.store'), $this->materials())->assertRedirect()->assertSessionHasNoErrors();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $number = $doc->number;
        $items = $doc->items;
        $this->assertSame('PPC_COMPLETION', $doc->status);
        $this->assertSame($fisty->id, $doc->created_by);
        $this->assertSame('PT NIB', $doc->company);
        $this->assertArrayNotHasKey('quantity', $doc->items[0]);
        $this->get(route('documents.show', $doc))->assertOk()->assertSee('PR-2026-001');
        $this->assertNull($doc->gateCode());
        $this->assertFalse($doc->actionableBy($fisty));
        Notification::assertSentTo($ppc, \App\Notifications\DocumentUpdated::class);
        $this->get(route('documents.edit', $doc))->assertForbidden();
        $this->loginAs($ppc)->get(route('documents.index', ['queue' => 1]))->assertOk()->assertSee($number);
        $this->get(route('documents.edit', $doc))->assertOk()->assertSee('Finish grinding Machine')->assertSee('Nama penerima')->assertDontSee('data-add-goods', false);
        $this->put(route('documents.update', $doc), $this->completion($doc))->assertRedirect()->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame('DRAFT', $doc->status);
        $this->post(route('ppc.weigh-authenticated', $doc), ['inspection_version' => $doc->inspectionVersion(), 'gross_weight' => 180])->assertRedirect()->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame('SALES_APPROVAL', $doc->status);
        $this->assertSame($number, $doc->number);
        $this->assertSame($items[0]['name'], $doc->items[0]['name']);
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
        $this->assertSame($items[0]['name'], $doc->items[0]['name']);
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
        $data['goods_name'] = 'Revisi nama barang';
        $data['submission_intent'] = 'submit';
        $this->loginAs($owner)->put(route('documents.update', $doc), $data)->assertRedirect()->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame('PPC_COMPLETION', $doc->status);
        $this->assertSame('Revisi nama barang', $doc->items[0]['name']);
        $this->assertCount(1, $doc->items);
    }

    public function test_ppc_cannot_change_or_drop_materials_and_must_complete_required_information(): void
    {
        $this->loginAs(User::where('username', 'mkm02119')->firstOrFail())->post(route('documents.store'), $this->materials())->assertRedirect();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $data = $this->completion($doc);
        $data['items'] = [];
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
        $this->assertCount(1, $doc->fresh()->items);
    }

    public function test_returned_document_goes_back_to_ppc_and_materials_stay_locked(): void
    {
        $fisty = User::where('username', 'mkm02119')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $this->loginAs($fisty)->post(route('documents.store'), $this->materials())->assertRedirect();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $this->loginAs($ppc)->put(route('documents.update', $doc), $this->completion($doc))->assertRedirect();
        $doc->refresh();
        $this->post(route('ppc.weigh-authenticated', $doc), ['inspection_version' => $doc->inspectionVersion(), 'gross_weight' => 180])->assertRedirect();
        app(DocumentWorkflow::class)->transition($doc, $fisty, 'return', 'Data kendaraan perlu diperbaiki.');
        $doc->refresh();
        $this->assertSame('DRAFT', $doc->status);
        $this->assertFalse($doc->editableBy($fisty));
        $this->assertTrue($doc->editableBy($ppc));
        $this->get(route('documents.index', ['queue' => 1]))->assertOk()->assertSee($doc->number);
        $this->post(route('documents.transition', $doc), ['action' => 'submit', 'confirmed' => 1])->assertSessionHasErrors('action');
        $this->put(route('documents.update', $doc), $this->completion($doc))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('DRAFT', $doc->fresh()->status);
        $doc->refresh();
        $this->post(route('ppc.weigh-authenticated', $doc), ['inspection_version' => $doc->inspectionVersion(), 'gross_weight' => 180])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('SALES_APPROVAL', $doc->fresh()->status);
    }

    public function test_fisty_form_is_disposal_only_and_note_must_be_one_of_the_three_options(): void
    {
        $this->loginAs(User::where('username', 'mkm02119')->firstOrFail());
        $this->post(route('documents.store'), $this->materials('SCRAP'))->assertSessionHasErrors('type');
        $this->post(route('documents.store'), [...$this->materials(), 'note' => 'custom'])->assertSessionHasErrors('note');
        $this->post(route('documents.store'), [...$this->materials(), 'pr_number' => ''])->assertSessionHasErrors('pr_number');
        $this->assertDatabaseCount('delivery_documents', 0);
        foreach (DeliveryDocument::DISPOSAL_NOTES as $note => $text) {
            $this->post(route('documents.store'), [...$this->materials(), 'note' => $note, 'destruction_date' => null])->assertRedirect()->assertSessionHasNoErrors();
            $doc = DeliveryDocument::latest('id')->firstOrFail();
            $this->assertSame($text, $doc->disposalNote());
            foreach (['release', 'smb', 'delivery'] as $template) {
                $response = $this->get(route('documents.print', [$doc, 'template' => $template]))->assertOk()->assertSee($text);
                if ($template === 'release') {
                    $response->assertSee('PR-2026-001')->assertSee('11.00 WIB - selesai')->assertSee('PT NIB')->assertSee('MKM 2')->assertDontSee('Tanggal Penjualan');
                }
            }
        }
    }

    public function test_ppc_enriches_quantity_but_cannot_replace_source_names_or_request_details(): void
    {
        $this->loginAs(User::where('username', 'mkm02119')->firstOrFail())->post(route('documents.store'), $this->materials())->assertRedirect();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $source = $doc->disposalRequest();
        $this->loginAs(User::where('username', 'mkm01868')->firstOrFail());
        $data = $this->completion($doc);
        $data['items'][0]['name'] = 'Barang lain';
        $this->put(route('documents.update', $doc), $data)->assertSessionHasErrors('items');
        $data = $this->completion($doc);
        $data['items'][0]['quantity'] = 15;
        $data['company'] = 'Buyer lain';
        $data['notes'] = 'Note lain';
        $data['workflow_reference'] = 'PR-LAIN';
        $data['form_details'] += ['location' => 'Tempat lain', 'sale_time' => 'Waktu lain', 'disposal_date' => '2027-01-01', 'sales_reference' => 'PR-LAIN'];
        $this->put(route('documents.update', $doc), $data)->assertRedirect()->assertSessionHasNoErrors();
        $doc->refresh();
        $this->assertSame($source, $doc->disposalRequest());
        $this->assertSame('PT NIB', $doc->company);
        $this->assertSame('PR-2026-001', $doc->workflow_reference);
        $this->assertSame('MKM 2', $doc->form_details['location']);
        $this->assertEquals(15, $doc->items[0]['quantity']);
        $this->assertSame($source['goods_name'], $doc->items[0]['name']);
        $this->assertSame($doc->disposalNote(), $doc->notes);
        $this->get(route('documents.print', [$doc, 'template' => 'release']))->assertOk()->assertSee('PR-2026-001')->assertSee('20 Dec 2026')->assertDontSee('Buyer lain');
    }

    public function test_ppc_selects_an_existing_application_instead_of_creating_another_disposal(): void
    {
        $fisty = User::where('username', 'mkm02119')->firstOrFail();
        $ppc = User::where('username', 'mkm01868')->firstOrFail();
        $this->loginAs($ppc)->get(route('documents.create', ['type'=>'DISPOSAL']))->assertOk()->assertSee('Belum ada pengajuan Disposal');
        $this->loginAs($fisty)->post(route('documents.store'), $this->materials())->assertSessionHasNoErrors();
        $doc = DeliveryDocument::latest('id')->firstOrFail();
        $this->post(route('documents.store'), [...$this->materials(), 'pr_number'=>'PR-DRAF', 'submission_intent'=>'draft'])->assertSessionHasNoErrors();
        $draft = DeliveryDocument::latest('id')->firstOrFail();
        $this->loginAs($ppc)->get(route('documents.create', ['type'=>'DISPOSAL']))->assertOk()
            ->assertSee($doc->number)->assertSee('PR-2026-001')->assertSee('Lanjutkan SMB')->assertSee(route('documents.edit', $doc), false)
            ->assertViewHas('documents', fn ($documents) => ! $documents->getCollection()->contains('id', $draft->id))
            ->assertDontSee('PR-DRAF');
        $this->get(route('documents.create', ['type'=>'DISPOSAL', 'q'=>'PR-2026-001']))->assertOk()->assertSee($doc->number);
        $this->post(route('documents.store'), [...$this->completion($doc), 'source_document_id'=>$doc->id])->assertSessionHasErrors('type');
        $this->assertDatabaseCount('delivery_documents', 2);
        $this->get(route('documents.edit', $doc))->assertOk()->assertSee('name="_token"', false)->assertDontSee('@csrf');
        $this->put(route('documents.update', $doc), $this->completion($doc))->assertSessionHasNoErrors();
        $this->get(route('documents.create', ['type'=>'DISPOSAL']))->assertOk()
            ->assertViewHas('documents', fn ($documents) => ! $documents->getCollection()->contains('id', $doc->id));
        $this->loginAs(User::factory()->create(['role'=>'VIEWER']))->get(route('documents.create', ['type'=>'DISPOSAL']))->assertForbidden();
    }

    public function test_create_and_edit_render_real_csrf_fields_without_blade_directive_text(): void
    {
        $this->loginAs(User::where('username', 'mkm01868')->firstOrFail())->get(route('documents.create'))->assertOk()
            ->assertSee('name="_token"', false)->assertDontSee('@csrf')->assertSee('data-document-type-route', false);
    }
}
