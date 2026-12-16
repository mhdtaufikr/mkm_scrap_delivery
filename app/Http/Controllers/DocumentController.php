<?php

namespace App\Http\Controllers;

use App\Models\DeliveryDocument;
use App\Models\User;
use App\Services\ApprovalConfiguration;
use App\Services\DocumentWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class DocumentController extends Controller
{
    private function filtered(Request $request)
    {
        $filters = $request->validate(['q' => 'nullable|string|max:100', 'status' => 'nullable|string|max:50', 'type' => ['nullable', Rule::in(['SCRAP', 'DISPOSAL'])], 'queue' => 'nullable|in:1']);
        $query = DeliveryDocument::query();
        if ($filters['q'] ?? null) {
            $term = '%'.$filters['q'].'%';
            $query->where(fn ($q) => $q->where('number', 'like', $term)->orWhere('company', 'like', $term)->orWhere('driver_name', 'like', $term)->orWhere('plate_number', 'like', $term)->orWhere('workflow_reference', 'like', $term)->orWhere('goods_description', 'like', $term));
        }
        foreach (['status', 'type'] as $key) {
            if ($filters[$key] ?? null) {
                $query->where($key, $filters[$key]);
            }
        }
        if ($request->boolean('queue')) {
            $user = $request->user();
            $query->where('status', '!=', 'COMPLETED')->where(function ($q) use ($user) {
                $q->where('pending_role_code', $user->role)->orWhereJsonContains('pending_user_ids', $user->id);
                if ($user->canCreateDocuments()) {
                    $q->orWhere(fn ($owner) => $owner->where('pending_owner_only', true)->where('created_by', $user->id));
                }
                if ($user->canCompleteDocuments()) {
                    $q->orWhere('status', 'PPC_COMPLETION')
                        ->orWhere(fn ($draft) => $draft->where('material_prepared', true)->where('status', 'DRAFT'));
                }
            });
        }

        return $query;
    }

    public function dashboard(Request $request)
    {
        $query = $this->filtered($request);
        $counts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('dashboard', ['counts' => $counts, 'total' => $counts->sum(), 'documents' => $query->with('creator')->latest()->limit(6)->get(), 'approvalFlow' => app(ApprovalConfiguration::class)->active('SCRAP')]);
    }

    public function index(Request $request)
    {
        $query = $this->filtered($request);
        $total = (clone $query)->count();
        $closed = (clone $query)->where('status', 'COMPLETED')->count();

        return view('documents.index', ['documents' => $query->with('creator')->latest()->paginate(15)->withQueryString(), 'total' => $total, 'closed' => $closed]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canCreateDocuments(), 403);

        $selection = $request->validate(['type' => ['nullable', Rule::in(['SCRAP', 'DISPOSAL'])], 'q' => 'nullable|string|max:100']);
        if (! $request->user()->canPrepareMaterials() && ($selection['type'] ?? null) === 'DISPOSAL') {
            $query = DeliveryDocument::with('creator')->where('type', 'DISPOSAL')
                ->where('material_prepared', true)->where('status', 'PPC_COMPLETION')
                ->whereNotNull('form_details->disposal_request');
            if ($term = $selection['q'] ?? null) {
                $query->where(fn ($q) => $q->where('number', 'like', '%'.$term.'%')->orWhere('workflow_reference', 'like', '%'.$term.'%')->orWhere('goods_description', 'like', '%'.$term.'%'));
            }

            return view('documents.select-disposal', ['documents' => $query->latest('id')->paginate(15)->withQueryString()]);
        }

        return view($request->user()->canPrepareMaterials() ? 'documents.material-form' : 'documents.form', ['document' => new DeliveryDocument([
            'type' => $request->user()->canPrepareMaterials() ? 'DISPOSAL' : 'SCRAP',
            'document_date' => today(),
            'departure_at' => now(),
        ])]);
    }

    private function validated(Request $request, ?DeliveryDocument $document = null, bool $materialOnly = false): array
    {
        if ($materialOnly && (! $document || $document->disposalRequest())) {
            return $this->validatedDisposalRequest($request, $document);
        }
        if ($materialOnly) {
            $request->replace($request->only(['type', 'document_date', 'items', 'notes']));
        }
        $required = $materialOnly ? 'nullable' : 'required';
        if (is_array($request->input('items'))) {
            $items = array_map(function ($item) {
                foreach (['pallet', 'posts'] as $field) {
                    if (array_key_exists($field, $item) && $item[$field] !== null) {
                        $item[$field] = (string) $item[$field];
                    }
                }

                return $item;
            }, $request->input('items'));
            $request->merge(['items' => $items]);
        }
        if ($request->input('type') === 'DISPOSAL' && ($request->filled('release_date') || $request->filled('release_time'))) {
            $request->validate(['release_date' => 'required|date_format:Y-m-d', 'release_time' => 'required|date_format:H:i']);
            $request->merge(['departure_at' => $request->input('release_date').' '.$request->input('release_time')]);
        }
        $data = $request->validate([
            'type' => ['required', Rule::in($document ? [$document->type] : ['SCRAP', 'DISPOSAL'])], 'document_date' => 'required|date',
            'departure_at' => 'nullable|date|after_or_equal:document_date',
            'company' => $required.'|string|max:200',
            'destination' => $required.'|string|max:255', 'vehicle' => $required.'|string|max:100',
            'plate_number' => $required.'|string|max:30', 'goods_description' => 'nullable|required_without:items|string|max:5000',
            'workflow_reference' => 'nullable|string|max:100', 'notes' => 'nullable|string|max:3000',
            'items' => ($materialOnly ? 'required' : 'nullable').'|array|min:1|max:50',
            'items.*' => 'array:code,name,quantity,unit,pallet,posts,remarks,net_weight,gross_weight',
            'items.*.code' => 'nullable|string|max:60',
            'items.*.name' => 'required|string|max:'.($document?->disposalRequest() ? '5000' : '255'),
            'items.*.quantity' => 'required|numeric|gt:0|max:999999999',
            'items.*.unit' => 'required|string|max:30',
            'items.*.pallet' => 'nullable|string|max:60',
            'items.*.posts' => 'nullable|string|max:60',
            'items.*.remarks' => 'nullable|string|max:255',
            'items.*.net_weight' => 'nullable|numeric|min:0|max:999999999',
            'items.*.gross_weight' => 'nullable|numeric|gte:items.*.net_weight|max:999999999',
            'form_details' => 'nullable|array:net_weight,department,loader_name,attachments,letter_city,letter_number,recipient_hr,recipient_ppc,sales_reference,sales_reference_date,origin_department,disposal_date,sale_date,sale_time,buyer_contact,location',
            'form_details.net_weight' => 'nullable|'.($materialOnly ? '' : 'required_if:type,DISPOSAL|').'numeric|min:0|max:999999999',
            'form_details.department' => 'nullable|string|max:150',
            'form_details.loader_name' => 'nullable|string|max:150',
            'form_details.attachments' => 'nullable|in:none,attached',
            'form_details.letter_city' => 'nullable|string|max:100',
            'form_details.letter_number' => 'nullable|string|max:100',
            'form_details.recipient_hr' => 'nullable|string|max:255',
            'form_details.recipient_ppc' => 'nullable|string|max:255',
            'form_details.sales_reference' => 'nullable|string|max:150',
            'form_details.sales_reference_date' => 'nullable|date',
            'form_details.origin_department' => 'nullable|string|max:150',
            'form_details.disposal_date' => 'nullable|date',
            'form_details.sale_date' => 'nullable|date',
            'form_details.sale_time' => 'nullable|string|max:100',
            'form_details.buyer_contact' => 'nullable|string|max:200',
            'form_details.location' => 'nullable|string|max:200',
            'receiver_name' => $document?->material_prepared && ! $materialOnly ? 'required|string|max:150' : 'prohibited',

        ]);
        if (! empty($data['items'])) {
            $data['items'] = array_values($data['items']);
            $data['goods_description'] = implode("\n", array_map(fn ($item) => $item['name'].' - '.($item['quantity'] ?? '').' '.($item['unit'] ?? ''), $data['items']));
        }
        $data['driver_name'] = $document?->driver_name ?? '';
        if ($materialOnly) {
            $data += ['company' => '', 'destination' => '', 'vehicle' => '', 'plate_number' => ''];
        } elseif ($document?->material_prepared) {
            $request->validate(['form_details.loader_name' => 'required|string|max:150']);
            $data['driver_name'] = $data['form_details']['loader_name'];
        }

        return $data;
    }

    private function validatedDisposalRequest(Request $request, ?DeliveryDocument $document): array
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(['DISPOSAL'])],
            'pr_number' => 'required|string|max:100',
            'goods_name' => 'required_without:items|nullable|string|max:5000',
            'items' => 'sometimes|required|array|min:1|max:50',
            'items.*' => 'array:name',
            'items.*.name' => 'required|string|max:5000',
            'destruction_date' => 'nullable|date_format:Y-m-d',
            'time' => 'required|string|max:100',
            'buyer' => 'required|string|max:200',
            'place' => 'required|string|max:200',
            'note' => ['required', Rule::in(array_keys(DeliveryDocument::DISPOSAL_NOTES))],
        ]);
        unset($data['type']);
        $items = array_values($data['items'] ?? \App\Services\DisposalItems::fromRequest($data));
        if (isset($data['items'])) {
            $data['goods_name'] = implode("\n", array_map(fn ($item, $index) => ($index + 1).'. '.$item['name'], $items, array_keys($items)));
            $data['items'] = $items;
        }
        if (count($items) > 50 || strlen($data['goods_name']) > 20000) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Maksimal 50 barang dan total 20.000 karakter.']);
        }

        return [
            'type' => 'DISPOSAL', 'document_date' => $document?->document_date ?? today(),
            'workflow_reference' => $data['pr_number'], 'company' => $data['buyer'],
            'driver_name' => '', 'destination' => '', 'vehicle' => '', 'plate_number' => '',
            'goods_description' => $data['goods_name'], 'items' => $items,
            'notes' => DeliveryDocument::DISPOSAL_NOTES[$data['note']],
            'form_details' => [
                'disposal_request' => $data, 'sales_reference' => $data['pr_number'],
                'disposal_date' => $data['destruction_date'] ?? null, 'sale_time' => $data['time'], 'location' => $data['place'],
            ],
        ];
    }

    public function print(Request $request, DeliveryDocument $document)
    {
        $data = $request->validate(['template' => ['required', Rule::in(['smb', 'delivery', 'release'])]]);

        return response()->view('documents.print', ['document' => $document->load('creator', 'events.user'), 'template' => $data['template']])
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request, DocumentWorkflow $workflow)
    {
        abort_unless($request->user()->canCreateDocuments(), 403);
        $submissionIntent = $request->validate(['submission_intent' => 'nullable|in:draft,submit'])['submission_intent'] ?? 'draft';
        $materialOnly = $request->user()->canPrepareMaterials();
        if (! $materialOnly && $request->input('type') === 'DISPOSAL') {
            throw \Illuminate\Validation\ValidationException::withMessages(['type' => 'Disposal wajib diajukan Fisty/Procurement terlebih dahulu. Pilih pengajuan Disposal untuk melanjutkan SMB.']);
        }
        $data = $this->validated($request, null, $materialOnly);
        $doc = DB::transaction(function () use ($data, $request, $submissionIntent, $workflow, $materialOnly) {
            $doc = DeliveryDocument::create([...$data, 'created_by' => $request->user()->id, 'material_prepared' => $materialOnly, 'status' => $materialOnly ? 'MATERIAL_DRAFT' : 'DRAFT']);
            $number = $doc->type === 'SCRAP'
                ? 'SMB-'.now()->format('Ym').'-'.str_pad($doc->id, 6, '0', STR_PAD_LEFT)
                : $this->nextDisposalNumber($doc->document_date);
            $doc->update(['number' => $number]);
            if ($doc->type === 'DISPOSAL' && ! $materialOnly) {
                $doc->issuePpcCode();
            }
            $doc->events()->create(['user_id' => $request->user()->id, 'actor_role' => $request->user()->role, 'action' => 'created', 'to_status' => $doc->status]);
            if ($materialOnly && $submissionIntent === 'submit') {
                $this->sendToPpc($doc, $request->user());
            } elseif ($submissionIntent === 'submit' && $doc->type === 'SCRAP') {
                $workflow->transition($doc, $request->user(), 'submit');
            }

            return $doc;
        });

        $message = $materialOnly ? ($doc->status === 'PPC_COMPLETION' ? 'Material dikirim ke PPC. Nomor dokumen: ' : 'Draf material tersimpan. Nomor dokumen: ').$doc->number : ($doc->fresh()->status === 'DRAFT'
            ? ($doc->type === 'DISPOSAL' ? 'Disposal saved. Continue gross weighing through PPC Gate. Document number: '.$doc->number : 'Draft saved. Document number: '.$doc->number)
            : 'Document saved and sent for approval. Document number: '.$doc->number);

        return redirect()->route('documents.show', $doc)->with('success', $message);
    }

    private function sendToPpc(DeliveryDocument $doc, User $actor): void
    {
        $doc->update(['status' => 'PPC_COMPLETION']);
        $doc->events()->create(['user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'send_to_ppc', 'action_label' => 'Material dikirim ke PPC', 'from_status' => 'MATERIAL_DRAFT', 'to_status' => 'PPC_COMPLETION']);
        $recipients = User::with('roleRecord')->get()->filter(fn ($user) => $user->canCompleteDocuments());
        app(\App\Services\DocumentNotifications::class)->send($recipients, $doc, $actor->name.' · Material siap dilengkapi PPC');
    }

    private function nextDisposalNumber($date): string
    {
        $year = $date->format('Y');
        $serial = DeliveryDocument::where('type', 'DISPOSAL')->where('number', 'like', 'MKM/JKT/%/%/'.$year)
            ->lockForUpdate()->pluck('number')->map(function ($number) {
                return (int) (explode('/', $number)[2] ?? 0);
            })->max() + 1;
        $romanMonths = [1 => 'I', 2 => 'II', 3 => 'III', 4 => 'IV', 5 => 'V', 6 => 'VI', 7 => 'VII', 8 => 'VIII', 9 => 'IX', 10 => 'X', 11 => 'XI', 12 => 'XII'];

        return sprintf('MKM/JKT/%04d/%s/%s', $serial, $romanMonths[(int) $date->format('n')], $year);
    }

    public function show(DeliveryDocument $document)
    {
        return view('documents.show', ['document' => $document->load('creator', 'events.user')]);
    }

    public function securityPhoto(DeliveryDocument $document, int $photo = 0)
    {
        $path = $document->securityPhotos()[$photo] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function edit(Request $request, DeliveryDocument $document)
    {
        abort_unless($document->editableBy($request->user()), 403);

        $view = $document->status === 'MATERIAL_DRAFT'
            ? ($document->disposalRequest() ? 'documents.material-form' : 'documents.legacy-material-form')
            : 'documents.form';

        return view($view, compact('document'));
    }

    public function update(Request $request, DeliveryDocument $document, DocumentWorkflow $workflow)
    {
        $submissionIntent = $request->validate(['submission_intent' => 'nullable|in:draft,submit'])['submission_intent'] ?? 'draft';
        DB::transaction(function () use ($document, $request, $submissionIntent, $workflow) {
            $doc = DeliveryDocument::lockForUpdate()->findOrFail($document->id);
            abort_unless($doc->editableBy($request->user()), 403);
            $from = $doc->status;
            $materialOnly = $from === 'MATERIAL_DRAFT';
            if ($doc->material_prepared && ! $materialOnly) {
                $request->validate(['inspection_version' => 'required|string|size:64']);
                abort_unless(hash_equals($doc->inspectionVersion(), $request->input('inspection_version')), 409, 'Data dokumen berubah. Muat ulang halaman.');
                if ($source = $doc->disposalRequest()) {
                    $items = $request->input('items');
                    $expected = array_column($doc->materialItems(), 'name');
                    if (! is_array($items) || array_keys($items) !== array_keys($expected) || array_column($items, 'name') !== $expected) {
                        throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Nama barang harus sesuai dengan pengajuan Disposal. Barang tidak boleh diganti atau ditambah.']);
                    }
                    $request->merge(['company' => $source['buyer'], 'workflow_reference' => $source['pr_number'], 'notes' => $doc->disposalNote()]);
                } elseif ($request->has('items') && $request->input('items') != $doc->items) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Material dokumen tidak boleh diubah oleh PPC.']);
                }
                if (! $doc->disposalRequest()) {
                    $request->merge(['items' => $doc->items]);
                }
            }
            $data = $this->validated($request, $doc, $materialOnly);
            if (! $materialOnly && $doc->disposalRequest()) {
                $sourceDetails = $doc->form_details;
                $data['form_details'] = [...($data['form_details'] ?? []), ...array_intersect_key($sourceDetails, array_flip(['disposal_request', 'sales_reference', 'disposal_date', 'sale_time', 'location']))];
            }
            abort_if($doc->type !== $data['type'], 422, 'Document type cannot be changed after a number is assigned.');
            $doc->update($data);
            if ($doc->material_prepared && ! $materialOnly) {
                $doc->update(['status' => 'DRAFT', 'ppc_completed_by' => $request->user()->id]);
            }
            if ($doc->type === 'DISPOSAL' && ! $doc->ppc_code_hash && ! $materialOnly) {
                $doc->issuePpcCode();
            }
            $doc->events()->create(['user_id' => $request->user()->id, 'actor_role' => $request->user()->role, 'action' => 'updated', 'from_status' => $from, 'to_status' => $doc->status]);
            if ($materialOnly && $submissionIntent === 'submit') {
                $this->sendToPpc($doc, $request->user());
            } elseif ($submissionIntent === 'submit' && $doc->type === 'SCRAP') {
                $workflow->transition($doc, $request->user(), 'submit');
            }
        });

        $message = match ($document->fresh()->status) {
            'PPC_COMPLETION' => 'Material dikirim ke PPC.',
            'MATERIAL_DRAFT' => 'Draf material tersimpan.',
            'DRAFT' => $document->type === 'DISPOSAL' ? 'Data lengkap tersimpan. Lanjutkan Timbang 2 melalui PPC.' : 'Draft updated.',
            default => 'Document updated and sent for approval.',
        };

        return redirect()->route('documents.show', $document)->with('success', $message);
    }

    public function transition(Request $request, DeliveryDocument $document, DocumentWorkflow $workflow)
    {
        abort_unless($document->actionableBy($request->user()), 403);
        $data = $request->validate([
            'action' => 'required|in:submit,next,delegate,approve,return,handover,release',
            'notes' => 'nullable|string|max:3000', 'confirmed' => 'required|accepted',
            'receiver_name' => 'required_if:action,handover|nullable|string|max:150',
            'evidence' => 'required_if:action,handover|nullable|file|mimes:pdf,png,jpg,jpeg|max:5120',
            'actual_actor_name' => [Rule::requiredIf(in_array($document->status, ['WAREHOUSE_PICKUP', 'DRIVER_HANDOVER'], true)), 'nullable', 'string', 'min:3', 'max:150'],
            'driver_name' => [Rule::requiredIf($document->status === 'DRIVER_HANDOVER' && $request->input('action') === 'release'), 'nullable', 'string', 'min:3', 'max:150'],
        ]);
        $path = null;
        try {
            $handover = [];
            if ($data['action'] === 'handover') {
                $path = $request->file('evidence')->store('handover', 'local');
                $handover = ['handover_path' => $path, 'receiver_name' => $data['receiver_name']];
            }
            $workflow->transition($document, $request->user(), $data['action'], $data['notes'] ?? null, $handover, ['actual_actor_name' => $data['actual_actor_name'] ?? null, 'driver_name' => $data['driver_name'] ?? null]);
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }

        return back()->with('success', 'Action saved. Notifications have been created and email updates are queued for eligible recipients.');
    }

    public function evidence(DeliveryDocument $document)
    {
        abort_unless($document->handover_path && Storage::disk('local')->exists($document->handover_path), 404);

        return Storage::disk('local')->download($document->handover_path, $document->number.'-serah-terima.'.pathinfo($document->handover_path, PATHINFO_EXTENSION));
    }

    public function eventEvidence(DeliveryDocument $document, int $event)
    {
        $record = $document->events()->findOrFail($event);
        abort_unless($record->evidence_path && Storage::disk('local')->exists($record->evidence_path), 404);

        return Storage::disk('local')->download($record->evidence_path, $document->number.'-bukti-'.$record->id.'.'.pathinfo($record->evidence_path, PATHINFO_EXTENSION));
    }
}
