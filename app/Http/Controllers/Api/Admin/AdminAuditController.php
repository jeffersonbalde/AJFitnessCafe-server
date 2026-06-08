<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminAuditController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $perPage = min(100, max(1, (int) $request->integer('per_page', 25)));
        $q = trim((string) $request->input('q', ''));

        $rows = AuditLog::query()
            ->with('user')
            ->when($request->filled('action'), function ($query) use ($request): void {
                $query->where('action', (string) $request->input('action'));
            })
            ->when($request->filled('date_from'), function ($query) use ($request): void {
                $query->whereDate('created_at', '>=', (string) $request->input('date_from'));
            })
            ->when($request->filled('date_to'), function ($query) use ($request): void {
                $query->whereDate('created_at', '<=', (string) $request->input('date_to'));
            })
            ->when($q !== '', function ($query) use ($q): void {
                $like = '%'.$q.'%';
                $query->where(function ($sub) use ($like): void {
                    $sub->where('action', 'like', $like)
                        ->orWhere('target_type', 'like', $like)
                        ->orWhere('target_id', 'like', $like)
                        ->orWhereHas('user', function ($u) use ($like): void {
                            $u->where('name', 'like', $like)
                                ->orWhere('email', 'like', $like);
                        });
                });
            })
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        return AuditLogResource::collection($rows);
    }
}

