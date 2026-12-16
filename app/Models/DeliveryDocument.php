<?php

namespace App\Models;

use App\Services\ApprovalConfiguration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class DeliveryDocument extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'form_details' => 'array', 'document_date' => 'date', 'departure_at' => 'datetime', 'completed_at' => 'datetime', 'approval_snapshot' => 'array', 'pending_user_ids' => 'array', 'pending_owner_only' => 'boolean', 'security_photo_paths' => 'array', 'security_code_issued_at' => 'datetime', 'security_code_used_at' => 'datetime', 'ppc_code_issued_at' => 'datetime', 'ppc_code_used_at' => 'datetime', 'driver_signed_at' => 'datetime', 'sealed_at' => 'datetime'];
    }

    public const STATUSES = [
        'MATERIAL_DRAFT' => 'Draf material', 'PPC_COMPLETION' => 'Menunggu kelengkapan PPC',
        'DRAFT' => 'Draft', 'PROC_STAFF' => 'Procurement Staff Review',
        'PROC_DH' => 'Procurement DH Approval', 'HRD' => 'HRD Approval',
        'HANDOVER' => 'Signed Handover', 'SECURITY' => 'Security Inspection',
        'SALES_APPROVAL' => 'Procurement & Sales Approval', 'HRA_APPROVAL' => 'HRA Approval',
        'WAREHOUSE_PICKUP' => 'Warehouse Pickup', 'DRIVER_HANDOVER' => 'Security Inspection',
        'COMPLETED' => 'Completed',
    ];

    public const DISPOSAL_NOTES = [
        'weigh' => 'SEBELUM KELUAR, BARANG HARUS DITIMBANG TERLEBIH DAHULU DI MKM-1',
        'destroy_weigh' => 'SEBELUM KELUAR, "SECARA FUNGSIONAL PART HARUS DIRUSAK" DAN DITIMBANG TERLEBIH DAHULU DI MKM-1',
        'count' => 'SEBELUM KELUAR, BARANG HARUS DI HITUNG QUANTITY-NYA',
    ];

    public function disposalRequest(): ?array
    {
        return $this->type === 'DISPOSAL' ? data_get($this->form_details, 'disposal_request') : null;
    }

    public function disposalNote(): ?string
    {
        return self::DISPOSAL_NOTES[$this->disposalRequest()['note'] ?? ''] ?? null;
    }

    public function materialItems(): array
    {
        $items = $this->items ?? [];
        if ($source = $this->disposalRequest()) {
            $hasSavedDetails = count($items) === 1 && array_filter($items[0], fn ($value, $key) => $key !== 'name' && $value !== null && $value !== '', ARRAY_FILTER_USE_BOTH);
            if (count($items) === 1 && ! $hasSavedDetails && ($items[0]['name'] ?? null) === $source['goods_name']) {
                return \App\Services\DisposalItems::fromRequest($source);
            }
        }

        return $items;
    }

    public static function normalizeSecurityCode(string $code): string
    {
        $code = preg_replace('/^\s*MKM[-\s]*SMB\s*:\s*/i', '', $code);

        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code));
    }

    public static function securityCodeHash(string $code): string
    {
        return hash_hmac('sha256', self::normalizeSecurityCode($code), (string) config('app.key'));
    }

    public function issueSecurityCode(): string
    {
        do {
            $raw = strtoupper(Str::random(6));
            $hash = self::securityCodeHash($raw);
        } while (self::where('security_code_hash', $hash)->orWhere('ppc_code_hash', $hash)->exists());

        $code = $raw;
        $this->forceFill([
            'security_code_hash' => $hash,
            'security_code_encrypted' => Crypt::encryptString($code),
            'security_code_issued_at' => now(),
            'security_code_used_at' => null,
        ])->save();

        return $code;
    }

    public function securityCode(): ?string
    {
        return $this->security_code_encrypted ? Crypt::decryptString($this->security_code_encrypted) : null;
    }

    public static function ppcCodeHash(string $code): string
    {
        $normalized = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code));

        return hash_hmac('sha256', $normalized, (string) config('app.key'));
    }

    public function issuePpcCode(): string
    {
        do {
            $raw = strtoupper(Str::random(6));
            $hash = self::ppcCodeHash($raw);
        } while (self::where('ppc_code_hash', $hash)->orWhere('security_code_hash', $hash)->exists());

        $code = $raw;
        $this->forceFill([
            'ppc_code_hash' => $hash,
            'ppc_code_encrypted' => Crypt::encryptString($code),
            'ppc_code_issued_at' => now(),
            'ppc_code_used_at' => null,
        ])->save();

        return $code;
    }

    public function ppcCode(): ?string
    {
        return $this->ppc_code_encrypted ? Crypt::decryptString($this->ppc_code_encrypted) : null;
    }

    public function gateCodeHash(): ?string
    {
        return $this->type === 'DISPOSAL' && $this->ppc_code_hash
            ? $this->ppc_code_hash
            : $this->security_code_hash;
    }

    public function gateCode(): ?string
    {
        return $this->type === 'DISPOSAL' && $this->ppc_code_hash
            ? $this->ppcCode()
            : $this->securityCode();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function ppcCompleter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ppc_completed_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(DocumentEvent::class)->orderBy('id');
    }

    public function inspectionVersion(): string
    {
        return hash('sha256', $this->id.'|'.$this->getRawOriginal('updated_at').'|'.$this->events()->max('id'));
    }

    public function securityPhotos(): array
    {
        return collect($this->security_photo_paths ?? [])
            ->prepend($this->security_photo_path)
            ->filter(fn ($path) => is_string($path) && $path !== '')
            ->unique()
            ->values()
            ->all();
    }

    public function approvalRoute(): array
    {
        $definition = app(ApprovalConfiguration::class)->definition($this);
        if (! $definition || empty($definition['steps'])) {
            return [];
        }

        $steps = collect($definition['steps'])->sortBy('position')->values();
        $userIds = $steps->where('actor_mode', 'users')->flatMap(fn ($step) => $step['user_ids'] ?? [])->unique()->values();
        $users = User::whereIn('id', $userIds)->pluck('name', 'id');
        $roles = Role::whereIn('code', $steps->where('actor_mode', 'role')->pluck('role_code')->filter()->unique())->pluck('name', 'code');
        $lastReturnId = $this->events->where('action', 'return')->last()?->id ?? 0;
        $events = $this->events->where('id', '>', $lastReturnId);

        $route = $steps->map(function (array $step) use ($events, $users, $roles, $definition) {
            $event = $events->where('from_status', $step['code'])
                ->whereIn('action', ['next', 'approve', 'delegate', 'handover', 'release'])
                ->last();
            $assignees = match ($step['actor_mode'] ?? null) {
                'users' => collect($step['user_ids'] ?? [])->map(fn ($id) => $users[$id] ?? null)->filter()->values()->all(),
                'role' => [$roles[$step['role_code']] ?? ($step['role_code'] ?? 'Approver')],
                'owner' => [$this->ppcCompleter?->name ?? $this->creator?->name ?? 'Pembuat dokumen'],
                default => [],
            };

            return [
                'code' => $step['code'],
                'name' => __($step['name']),
                'assignees' => $assignees,
                'event' => $event,
                'state' => $event ? 'completed' : ($this->status === $step['code'] ? 'current' : ($this->status === 'DRAFT' && $step['code'] === ($definition['start_code'] ?? null) ? 'next' : 'upcoming')),
                'actor' => $event ? ($event->actual_actor_name ?: $event->security_officer_name ?: $event->user?->name) : null,
            ];
        })->all();

        if (($current = collect($route)->search(fn ($step) => $step['state'] === 'current')) !== false && isset($route[$current + 1]) && $route[$current + 1]['state'] === 'upcoming') {
            $route[$current + 1]['state'] = 'next';
        }

        if ($this->material_prepared) {
            $sent = $this->events->where('action', 'send_to_ppc')->last();
            $completed = $this->events->first(fn ($event) => $event->from_status === 'PPC_COMPLETION' && $event->action === 'updated');
            $route = [
                ['code' => 'MATERIAL_DRAFT', 'name' => 'Input material', 'assignees' => [$this->creator?->name], 'event' => $sent, 'state' => $sent ? 'completed' : 'current', 'actor' => $sent?->user?->name],
                ['code' => 'PPC_COMPLETION', 'name' => 'Kelengkapan SMB oleh PPC', 'assignees' => ['PPC'], 'event' => $completed, 'state' => $completed ? 'completed' : ($this->status === 'PPC_COMPLETION' ? 'current' : 'next'), 'actor' => $completed?->user?->name],
                ...$route,
            ];
        }

        return $route;
    }

    /** Only approvals from the current submission cycle belong on the printed form. */
    public function printedApproval(string $role): ?DocumentEvent
    {
        if ($this->status === 'DRAFT') {
            return null;
        }
        $events = $this->events->sortBy('id');
        $lastReturn = $events->where('action', 'return')->last()?->id ?? 0;
        $candidates = $events->filter(function (DocumentEvent $event) use ($role, $lastReturn) {
            if ($event->id <= $lastReturn) {
                return false;
            }
            if ($role === 'PROC_DH' && $event->actor_role === 'PROC_STAFF' && $event->action === 'delegate') {
                return true;
            }
            if ($role === 'PROC_DH' && $event->from_status === 'SALES_APPROVAL' && $event->action === 'approve') {
                return true;
            }
            if ($role === 'HRD' && $event->from_status === 'HRA_APPROVAL' && $event->action === 'approve') {
                return true;
            }

            return $event->actor_role === $role && in_array($event->action, ['approve', 'release'], true);
        });

        return $candidates->last();
    }

    public function statusLabel(): string
    {
        return $this->labelFor($this->status);
    }

    public function editableBy(User $user): bool
    {
        if ($this->material_prepared) {
            return $this->status === 'MATERIAL_DRAFT'
                ? $user->canPrepareMaterials() && $this->created_by === $user->id
                : in_array($this->status, ['PPC_COMPLETION', 'DRAFT'], true) && $user->canCompleteDocuments();
        }
        return $this->status === 'DRAFT' && $user->hasPermission('documents.create') && $this->created_by === $user->id;
    }

    public function actionableBy(User $user): bool
    {
        return app(ApprovalConfiguration::class)->canAct($this, $user);
    }

    public function labelFor(string $status): string
    {
        if ($status === 'DRIVER_HANDOVER') {
            return 'Pemeriksaan Security';
        }

        return __($this->approval_snapshot['steps'][$status]['name'] ?? self::STATUSES[$status] ?? ApprovalStep::where('code', $status)->latest('id')->value('name') ?? $status);
    }

    public static function statusOptions(): array
    {
        $options = [...self::STATUSES, ...ApprovalStep::orderBy('id')->pluck('name', 'code')->all()];
        foreach (self::whereNotIn('status', array_keys($options))->distinct()->pluck('status') as $code) {
            $document = self::where('status', $code)->latest('id')->first();
            $options[$code] = $document?->approval_snapshot['steps'][$code]['name'] ?? $code;
        }

        return array_map(fn ($name) => __($name), $options);
    }

    public function actions(): array
    {
        return app(ApprovalConfiguration::class)->actions($this);
    }

    public function requiresHandover(): bool
    {
        return isset($this->actions()['handover']);
    }

    protected static function booted(): void
    {
        static::saving(function (self $doc) {
            $step = app(ApprovalConfiguration::class)->definition($doc)['steps'][$doc->status] ?? null;
            $doc->pending_owner_only = $doc->status === 'DRAFT' || ($step['actor_mode'] ?? null) === 'owner';
            $doc->pending_role_code = ($step['actor_mode'] ?? null) === 'role' ? $step['role_code'] : null;
            $doc->pending_user_ids = ($step['actor_mode'] ?? null) === 'users' ? $step['user_ids'] : [];
            if ($doc->material_prepared && ($step['actor_mode'] ?? null) === 'owner' && $doc->ppc_completed_by) {
                $doc->pending_owner_only = false;
                $doc->pending_user_ids = [$doc->ppc_completed_by];
            }
            if ($doc->status === 'MATERIAL_DRAFT') {
                $doc->pending_owner_only = true;
            }
            if ($doc->material_prepared && in_array($doc->status, ['PPC_COMPLETION', 'DRAFT'], true)) {
                $doc->pending_owner_only = false;
                $doc->pending_role_code = 'PPC';
            }
        });
    }
}
