<?php

namespace App\Http\Controllers\Asm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Asm\SalesAccountRequest;
use App\Models\Area;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Support\AsmScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Akun Sales (role ASM): ajukan & pantau akun sales milik ASM yang login (asm_id).
 *
 * - Akun baru: role sales, asm_id & created_by = ASM, status menunggu approval Master
 *   (belum bisa login sampai disetujui; diatur di login).
 * - Area tugas hanya dari area ASM saat ini (AsmScope: rotasi yang berjalan hari ini).
 * - Ubah hanya untuk akun Ditolak (revisi): status kembali menunggu, catatan penolakan
 *   dikosongkan, dan muncul lagi di Approval master. Akun menunggu/disetujui read-only.
 * - Sales milik ASM lain -> 404 (Route::bind 'salesAccount' di AppServiceProvider).
 */
class SalesAccountController extends Controller
{
    public const PER_PAGE = 15;

    public const STATUSES = [
        User::APPROVAL_APPROVED => 'Disetujui',
        User::APPROVAL_PENDING => 'Menunggu',
        User::APPROVAL_REJECTED => 'Ditolak',
    ];

    public const NO_AREA_MESSAGE = 'Anda belum ditugaskan ke area mana pun. Hubungi Master.';

    public function index(Request $request): View
    {
        $asm = $request->user();
        $scope = AsmScope::for($asm);
        $mine = fn () => User::query()->where('role', User::ROLE_SALES)->where('asm_id', $asm->id);

        $get = fn (string $key) => is_scalar($request->query($key)) ? trim((string) $request->query($key)) : '';
        
        // Pilihan area: area ASM saat ini + area sales miliknya (mis. area rotasi lama).
        $areaOptions = Area::query()
            ->whereIn('id', $scope->areaIds())
            ->orWhereIn('id', $mine()->whereNotNull('area_id')->select('area_id'))
            ->orderBy('name')
            ->get(['id', 'name']);
        
        $filters = [
            'q' => mb_substr($get('q'), 0, 100),
            'area' => ctype_digit($get('area')) && $areaOptions->contains('id', (int) $get('area')) ? $get('area') : '',
            'status' => in_array($get('status'), ['aktif', 'nonaktif'], true) ? $get('status') : '',
            'approval' => array_key_exists($get('approval'), self::STATUSES) ? $get('approval') : '',
        ];

        $sales = $mine()
            ->when($filters['q'] !== '', function (Builder $q) use ($filters) {
                $term = '%'.addcslashes($filters['q'], '%_\\').'%';
                $q->where(fn (Builder $w) => $w
                    ->where('name', 'like', $term)
                    ->orWhere('username', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('nickname', 'like', $term));
            })
            ->when($filters['area'] !== '', fn (Builder $q) => $q->where('area_id', $filters['area']))
            ->when($filters['status'] !== '', fn (Builder $q) => $q->where('is_active', $filters['status'] === 'aktif'))
            ->when($filters['approval'] !== '', fn (Builder $q) => $q->where('approval_status', $filters['approval']))
            ->with('area:id,name')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        $counts = $mine()->toBase()
            ->selectRaw('approval_status, COUNT(*) AS total')
            ->groupBy('approval_status')
            ->pluck('total', 'approval_status');

        return view('asm.sales-accounts.index', [
            'sales' => $sales,
            'filters' => $filters,
            'areaOptions' => $areaOptions,
            'statuses' => self::STATUSES,
            'hasAreas' => $scope->hasAreas(),
            'stats' => [
                'total' => (int) $counts->sum(),
                'approved' => (int) ($counts[User::APPROVAL_APPROVED] ?? 0),
                'pending' => (int) ($counts[User::APPROVAL_PENDING] ?? 0),
                'rejected' => (int) ($counts[User::APPROVAL_REJECTED] ?? 0),
            ],
        ]);
    }

    public function create(Request $request): View|RedirectResponse
    {
        $scope = AsmScope::for($request->user());
        if (! $scope->hasAreas()) {
            return redirect()->route('asm.sales-accounts.index')->with('error', self::NO_AREA_MESSAGE);
        }

        return view('asm.sales-accounts.create', [
            'user' => new User(['role' => User::ROLE_SALES, 'position' => User::DEFAULT_POSITIONS[User::ROLE_SALES]]),
            'areaOptions' => $scope->areas(),
        ]);
    }

    public function store(SalesAccountRequest $request): RedirectResponse
    {
        $asm = $request->user();
        $data = $this->withDefaultPosition($request->validated());

        $user = User::create($data + [
            'role' => User::ROLE_SALES,
            'asm_id' => $asm->id,
            'created_by' => $asm->id,
            'is_active' => true,
            'approval_status' => User::APPROVAL_PENDING,
            'approved_by' => null,
            'approved_at' => null,
            'rejection_note' => null,
        ]);

        // Angka menu Approval master langsung ikut berubah.
        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()
            ->route('asm.sales-accounts.show', $user)
            ->with('success', "Akun {$user->username} diajukan. Menunggu persetujuan Master.");
    }

    public function show(User $salesAccount): View
    {
        $salesAccount->loadMissing(['area:id,name,is_active', 'approver:id,name', 'creator:id,name']);

        return view('asm.sales-accounts.show', ['user' => $salesAccount]);
    }

    public function edit(Request $request, User $salesAccount): View|RedirectResponse
    {
        if (! $salesAccount->isRejected()) {
            return $this->notRevisable($salesAccount);
        }

        $salesAccount->loadMissing(['area:id,name,is_active', 'approver:id,name']);

        return view('asm.sales-accounts.edit', [
            'user' => $salesAccount,
            'areaOptions' => AsmScope::for($request->user())->areas(),
        ]);
    }

    public function update(SalesAccountRequest $request, User $salesAccount): RedirectResponse
    {
        if (! $salesAccount->isRejected()) {
            return $this->notRevisable($salesAccount);
        }

        $data = $this->withDefaultPosition($request->validated());

        // NIK, rekening, dan password dikosongkan di form = tidak diubah.
        foreach (['nik', 'bni_account_number', 'password'] as $field) {
            if (blank($data[$field] ?? null)) {
                unset($data[$field]);
            }
        }

        // Diajukan ulang: kembali menunggu approval Master.
        $salesAccount->fill($data)->forceFill([
            'approval_status' => User::APPROVAL_PENDING,
            'approved_by' => null,
            'approved_at' => null,
            'rejection_note' => null,
        ])->save();

        app(ApprovalInboxService::class)->forgetMenuCount();

        return redirect()
            ->route('asm.sales-accounts.show', $salesAccount)
            ->with('success', "Akun {$salesAccount->username} diajukan. Menunggu persetujuan Master.");
    }

    private function notRevisable(User $salesAccount): RedirectResponse
    {
        return redirect()
            ->route('asm.sales-accounts.show', $salesAccount)
            ->with('error', 'Hanya akun yang ditolak yang bisa direvisi.');
    }

    /**
     * Jabatan kosong -> "Sales".
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withDefaultPosition(array $data): array
    {
        if (blank($data['position'] ?? null)) {
            $data['position'] = User::DEFAULT_POSITIONS[User::ROLE_SALES];
        }

        return $data;
    }
}
