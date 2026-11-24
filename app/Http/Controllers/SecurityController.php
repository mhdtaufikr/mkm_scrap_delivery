<?php

namespace App\Http\Controllers;

use App\Models\DeliveryDocument;
use App\Models\User;
use App\Services\DocumentWorkflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SecurityController extends Controller
{
    public function index()
    {
        return response()->view('security.index', $this->dashboardData())->header('Cache-Control', 'no-store, private');
    }

    public function dashboard()
    {
        $data = $this->dashboardData();

        return response()->json([
            'html' => view('security.partials.live-dashboard', $data)->render(),
            'count' => $data['documents']->count(),
            'refreshed_at' => now()->format('H:i:s'),
        ])->header('Cache-Control', 'no-store, private');
    }

    private function dashboardData(): array
    {
        $documents = DeliveryDocument::query()
            ->whereIn('type', ['SCRAP', 'DISPOSAL'])
            ->whereIn('status', ['DRIVER_HANDOVER'])
            ->with(['events' => fn ($query) => $query
                ->where('from_status', 'HRA_APPROVAL')
                ->where('action', 'approve')])
            ->latest('updated_at')
            ->limit(30)
            ->get();

        $pendingDocuments = DeliveryDocument::query()
            ->whereIn('type', ['SCRAP', 'DISPOSAL'])
            ->whereIn('status', ['SALES_APPROVAL', 'HRA_APPROVAL'])
            ->latest('updated_at')
            ->limit(30)
            ->get();

        return [
            'documents' => $documents,
            'pendingDocuments' => $pendingDocuments,
            'counts' => [
                'pending' => $pendingDocuments->count(),
                'ready' => $documents->count(),
            ],
        ];
    }

    public function lookup(Request $request)
    {
        $data = $request->validate(['security_code' => ['required', 'string', 'size:6']]);
        $key = 'security-code:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            throw ValidationException::withMessages(['security_code' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        $hash = DeliveryDocument::securityCodeHash($data['security_code']);
        $document = DeliveryDocument::whereIn('type', ['SCRAP', 'DISPOSAL'])
            ->where(function ($query) use ($hash) {
                $query->where(function ($disposal) use ($hash) {
                    $disposal->where('type', 'DISPOSAL')->where(function ($code) use ($hash) {
                        $code->where('ppc_code_hash', $hash)
                            ->orWhere(fn ($fallback) => $fallback->whereNull('ppc_code_hash')->where('security_code_hash', $hash));
                    });
                })->orWhere(fn ($scrap) => $scrap->where('type', 'SCRAP')->where('security_code_hash', $hash));
            })
            ->first();
        if (! $document || ! in_array($document->status, ['SALES_APPROVAL', 'HRA_APPROVAL', 'DRIVER_HANDOVER'], true) || $document->security_code_used_at) {
            RateLimiter::hit($key, 900);
            throw ValidationException::withMessages(['security_code' => 'Nomor unik tidak ditemukan atau dokumen belum siap diperiksa Security.']);
        }
        RateLimiter::clear($key);
        $request->session()->put('security_documents.'.$document->id, $hash);

        return redirect()->route('security.show', $document);
    }

    private function authorizeDocument(Request $request, DeliveryDocument $document): void
    {
        abort_unless(in_array($document->type, ['SCRAP', 'DISPOSAL'], true), 404);
        $verified = $request->session()->get('security_documents.'.$document->id);
        $codeHash = $document->gateCodeHash();
        abort_unless(is_string($verified) && $codeHash && hash_equals($codeHash, $verified), 403, 'Masukkan nomor unik dokumen terlebih dahulu.');
    }

    public function show(Request $request, DeliveryDocument $document)
    {
        $this->authorizeDocument($request, $document);
        return response()->view('security.show', ['document' => $document->load('creator', 'events.user')])->header('Cache-Control', 'no-store, private');
    }

    public function evidence(Request $request, DeliveryDocument $document)
    {
        $this->authorizeDocument($request, $document);
        abort_unless($document->handover_path && Storage::disk('local')->exists($document->handover_path), 404);

        return Storage::disk('local')->download($document->handover_path, $document->number.'-handover.'.pathinfo($document->handover_path, PATHINFO_EXTENSION));
    }

    public function photo(Request $request, DeliveryDocument $document, int $photo = 0)
    {
        $this->authorizeDocument($request, $document);
        $path = $document->securityPhotos()[$photo] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function approve(Request $request, DeliveryDocument $document, DocumentWorkflow $workflow)
    {
        $this->authorizeDocument($request, $document);
        $data = $request->validate([
            'inspection_version' => 'required|string|size:64', 'security_name' => 'required|string|min:3|max:150',
            'driver_name' => 'required|string|min:3|max:150',
            'goods_checked' => 'required|accepted', 'vehicle_checked' => 'required|accepted',
            'documents_checked' => 'required|accepted', 'notes' => 'nullable|string|max:1000',
            'security_photos' => 'nullable|array|max:10',
            'security_photos.*' => 'required|file|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        $photoPaths = [];
        try {
            DB::transaction(function () use ($request, $document, $workflow, $data, &$photoPaths) {
                $doc = DeliveryDocument::lockForUpdate()->findOrFail($document->id);
                $this->authorizeDocument($request, $doc);
                abort_unless(hash_equals($doc->inspectionVersion(), $data['inspection_version']), 409, 'Data dokumen berubah. Muat ulang halaman lalu periksa kembali.');
                abort_unless($doc->status === 'DRIVER_HANDOVER' && ! $doc->security_code_used_at, 409, 'Dokumen belum siap diperiksa atau nomor unik sudah ditutup.');
                $actor = User::where('username', 'security.gate')->lockForUpdate()->firstOrFail();
                abort_unless($doc->actionableBy($actor) && isset($doc->actions()['release']), 403, 'Dokumen belum siap diselesaikan oleh Security.');
                foreach ((array) $request->file('security_photos', []) as $photo) {
                    $photoPaths[] = $photo->store('security-checks/'.$doc->id, 'local');
                }
                if ($photoPaths) {
                    $doc->update(['security_photo_path' => $photoPaths[0], 'security_photo_paths' => $photoPaths]);
                }
                $workflow->transition($doc, $actor, 'release', $data['notes'] ?? null, [], [
                    'security_device_name' => 'Security PWA - unique number', 'security_officer_name' => trim($data['security_name']),
                    'actual_actor_name' => trim($data['security_name']), 'driver_name' => trim($data['driver_name']),
                ]);
                $doc->refresh()->update(['security_code_used_at' => now()]);
            });
        } catch (\Throwable $exception) {
            if ($photoPaths) {
                Storage::disk('local')->delete($photoPaths);
            }
            throw $exception;
        }

        return redirect()->route('security.show', $document)->with('success', 'Pemeriksaan selesai oleh '.trim($data['security_name']).'. Nomor unik sudah ditutup.');
    }
}
