<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * The audit log, read-only, for roles with "audit:read".
 */
class AuditController extends Controller
{
    public const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'area' => ['nullable', 'string', 'max:50', 'regex:/^[a-z_-]+$/'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        $tz = LocalTime::tz();
        $query = AuditLog::query()->latest('id');

        if ($area = $filters['area'] ?? null) {
            $query->where(fn ($q) => $q->where('action', $area)->orWhere('action', 'like', $area.'.%'));
        }

        if ($search = trim((string) ($filters['q'] ?? ''))) {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn ($q) => $q->where('action', 'like', $like)->orWhere('user_name', 'like', $like)
                ->orWhere('subject_label', 'like', $like)->orWhere('ip', 'like', $like));
        }

        // Dates are local days; stored times are UTC.
        if ($from = $filters['from'] ?? null) {
            $query->where('created_at', '>=', Carbon::parse($from, $tz)->startOfDay()->utc());
        }
        if ($to = $filters['to'] ?? null) {
            $query->where('created_at', '<=', Carbon::parse($to, $tz)->endOfDay()->utc());
        }

        return view('audit.index', [
            'entries' => $query->paginate(self::PER_PAGE)->withQueryString(),
            'areas' => AuditLog::query()->distinct()->pluck('action')
                ->map(fn ($action) => strtok($action, '.'))->unique()->sort()->values(),
            'filters' => $filters + ['q' => '', 'area' => '', 'from' => '', 'to' => ''],
        ]);
    }
}
