<?php

namespace App\Http\Controllers\Logistik;

use App\Http\Controllers\Controller;
use App\Models\Area;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Riwayat Approval (Logistik): semua pengajuan milik user yang login — Input Stok, Edit Stok,
 * dan SKU baru — beserta keputusan & catatan Master. Satu daftar (UNION) urut terbaru.
 */
class ApprovalHistoryController extends Controller
{
    public const PER_PAGE = 20;

    public const KINDS = [
        'input' => 'Input stok',
        'edit' => 'Edit stok',
        'sku' => 'SKU baru',
        'sku_change' => 'Perubahan SKU',
    ];

    public const STATUSES = [
        'pending' => 'Menunggu',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
    ];

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $get = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        $filters = [
            'q' => mb_substr($get('q'), 0, 100),
            'kind' => array_key_exists($get('kind'), self::KINDS) ? $get('kind') : '',
            'status' => array_key_exists($get('status'), self::STATUSES) ? $get('status') : '',
        ];

        $rows = DB::query()->fromSub($this->union($userId), 'h')
            ->when($filters['kind'] !== '', fn (Builder $q) => $q->where('kind', $filters['kind']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('status', $filters['status']))
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $like = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('product_name', 'like', $like)->orWhere('sku', 'like', $like));
            })
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $areas = Area::whereIn('id', $rows->getCollection()->pluck('area_id')->filter()->unique())->pluck('name', 'id');
        $deciders = DB::table('users')->whereIn('id', $rows->getCollection()->pluck('decided_by')->filter()->unique())->pluck('name', 'id');

        $rows->getCollection()->transform(fn (object $row) => (object) [
            ...(array) $row,
            'area' => $row->area_id ? ($areas[$row->area_id] ?? '-') : null,
            'decider' => $row->decided_by ? ($deciders[$row->decided_by] ?? '-') : null,
            'submitted_at' => Carbon::parse($row->submitted_at),
            'decided_at' => $row->decided_at ? Carbon::parse($row->decided_at) : null,
            'url' => match ($row->kind) {
                'input' => route('logistik.stock-inputs.show', $row->id),
                'edit' => route('logistik.stock-edits.show', $row->id),
                'sku_change' => route('logistik.products.show', $row->product_id),
                default => route('logistik.products.show', $row->id),
            },
        ]);

        $counts = DB::query()->fromSub($this->union($userId), 'h')
            ->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        return view('logistik.approval-history.index', [
            'rows' => $rows,
            'filters' => $filters,
            'kinds' => self::KINDS,
            'statuses' => self::STATUSES,
            'stats' => [
                'total' => (int) $counts->sum(),
                'pending' => (int) ($counts['pending'] ?? 0),
                'approved' => (int) ($counts['approved'] ?? 0),
                'rejected' => (int) ($counts['rejected'] ?? 0),
            ],
        ]);
    }

    /** Kolom seragam: kind, id, sku, product_name, area_id, quantity, stock_at_request, status, ... */
    private function union(int $userId): Builder
    {
        $stock = DB::table('stock_requests as sr')
            ->join('products as p', 'p.id', '=', 'sr.product_id')
            ->where('sr.submitted_by', $userId)
            ->select([
                'sr.type as kind', 'sr.id', 'sr.product_id', 'p.sku', 'p.name as product_name', 'sr.area_id',
                'sr.quantity', 'sr.stock_at_request', 'sr.status', 'sr.created_at as submitted_at',
                'sr.decided_by', 'sr.decided_at', 'sr.rejection_note',
            ]);

        $sku = DB::table('products as p')
            ->where('p.created_by', $userId)
            ->whereNull('p.deleted_at')
            ->select([
                DB::raw("'sku' as kind"), 'p.id', 'p.id as product_id', 'p.sku', 'p.name as product_name', DB::raw('NULL as area_id'),
                DB::raw('NULL as quantity'), DB::raw('NULL as stock_at_request'), 'p.approval_status as status', 'p.created_at as submitted_at',
                DB::raw("CASE WHEN p.approval_status = 'pending' THEN NULL ELSE p.approved_by END as decided_by"),
                DB::raw("CASE WHEN p.approval_status = 'pending' THEN NULL ELSE p.approved_at END as decided_at"),
                'p.rejection_note',
            ]);

        $skuChange = DB::table('product_change_requests as pcr')
            ->join('products as p', 'p.id', '=', 'pcr.product_id')
            ->where('pcr.submitted_by', $userId)
            ->select([
                DB::raw("'sku_change' as kind"), 'pcr.id', 'pcr.product_id', 'p.sku', 'p.name as product_name', DB::raw('NULL as area_id'),
                DB::raw('NULL as quantity'), DB::raw('NULL as stock_at_request'), 'pcr.status', 'pcr.created_at as submitted_at',
                'pcr.decided_by', 'pcr.decided_at', 'pcr.rejection_note',
            ]);

        return $stock->unionAll($sku)->unionAll($skuChange);
    }
}
