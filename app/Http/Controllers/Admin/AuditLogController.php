<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Admin → Audit Log: read-only list of who changed what. No edit or delete routes exist. */
class AuditLogController extends Controller
{
    public const ACTIONS = ['created', 'updated', 'deleted', 'restored', 'login', 'logout', 'exported', 'viewed_sensitive'];

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', AuditLog::class);

        $filters = [
            'user' => $request->integer('user') ?: null,
            'action' => in_array($request->query('action'), self::ACTIONS, true) ? $request->query('action') : '',
            'type' => array_key_exists((string) $request->query('type'), AuditLog::TYPES) ? $request->query('type') : '',
            'from' => $request->date('from')?->toDateString() ?? '',
            'to' => $request->date('to')?->toDateString() ?? '',
        ];

        $logs = AuditLog::query()
            ->with('user:id,name,username')
            ->when($filters['user'], fn ($q, $id) => $q->where('user_id', $id))
            ->when($filters['action'], fn ($q, $a) => $q->where('action', $a))
            ->when($filters['type'], fn ($q, $t) => $q->where('auditable_type', $t))
            ->when($filters['from'], fn ($q, $d) => $q->where('created_at', '>=', $d))
            ->when($filters['to'], fn ($q, $d) => $q->where('created_at', '<', now()->parse($d)->addDay()->toDateString()))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (AuditLog $l) => [
                'id' => $l->id,
                'at' => $l->created_at?->toIso8601String(),
                'user' => $l->user?->name ?? 'System',
                'action' => $l->action,
                'type' => AuditLog::TYPES[$l->auditable_type] ?? class_basename((string) $l->auditable_type),
                'record_id' => $l->auditable_id,
                'label' => $l->label,
                'old' => $l->old_values,
                'new' => $l->new_values,
                'ip' => $l->ip_address,
            ]);

        return Inertia::render('admin/AuditLogs', [
            'logs' => $logs,
            'filters' => $filters,
            'users' => User::whereIn('id', AuditLog::query()->whereNotNull('user_id')->distinct()->select('user_id'))
                ->orderBy('name')->get(['id', 'name'])->map(fn ($u) => ['value' => $u->id, 'label' => $u->name]),
            'actions' => self::ACTIONS,
            'types' => collect(AuditLog::TYPES)->map(fn ($label, $class) => ['value' => $class, 'label' => $label])->values(),
        ]);
    }
}
