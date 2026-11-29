<?php

namespace App\Http\Controllers\Asm;

use App\Enums\RequestStatus;
use App\Http\Controllers\Controller;
use App\Models\Outlet;
use App\Models\OutletChangeRequest;
use App\Services\OutletChangeRequestService;
use App\Support\AsmScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Pengajuan perubahan data outlet oleh ASM.
 */
class OutletChangeRequestController extends Controller
{
    public function __construct(private readonly OutletChangeRequestService $service)
    {
    }

    /**
     * API pencarian outlet untuk dropdown autocomplete (dalam scope ASM).
     */
    public function search(Request $request)
    {
        $user = $request->user();
        $scope = AsmScope::for($user);

        $q = trim($request->query('q', ''));

        $query = Outlet::query()
            ->whereIn('area_id', $scope->areaIds())
            ->with('area:id,name')
            ->orderBy('name');

        if ($q !== '') {
            $query->where(function ($query) use ($q) {
                $query->where('name', 'like', "%{$q}%")
                    ->orWhere('code', 'like', "%{$q}%")
                    ->orWhere('owner_name', 'like', "%{$q}%")
                    ->orWhere('address', 'like', "%{$q}%")
                    ->orWhereHas('area', function ($query) use ($q) {
                        $query->where('name', 'like', "%{$q}%");
                    });
            });
        }

        $outlets = $query->limit(10)->get();

        return response()->json([
            'outlets' => $outlets->map(fn ($outlet) => [
                'id' => $outlet->id,
                'name' => $outlet->name,
                'code' => $outlet->code,
                'area' => $outlet->area->name,
                'address' => $outlet->address,
                'owner_name' => $outlet->owner_name,
            ]),
        ]);
    }

    /**
     * API untuk mendapatkan detail outlet by ID (dalam scope ASM).
     */
    public function detail(Request $request, Outlet $outlet)
    {
        $user = $request->user();
        $scope = AsmScope::for($user);

        // Pastikan outlet dalam scope ASM
        abort_unless(in_array($outlet->area_id, $scope->areaIds()), 404);

        $outlet->load('area:id,name');

        return response()->json([
            'outlet' => [
                'id' => $outlet->id,
                'name' => $outlet->name,
                'code' => $outlet->code,
                'area' => $outlet->area->name,
                'owner_name' => $outlet->owner_name,
                'phone' => $outlet->phone,
                'type' => $outlet->type->value,
                'address' => $outlet->address,
                'latitude' => $outlet->latitude ? (string)$outlet->latitude : '',
                'longitude' => $outlet->longitude ? (string)$outlet->longitude : '',
            ],
        ]);
    }

    /**
     * Form pengajuan perubahan outlet.
     */
    public function create(Request $request): View
    {
        $user = $request->user();
        $scope = AsmScope::for($user);

        $outletId = $request->query('outlet');
        $outlet = null;

        if ($outletId) {
            $outlet = Outlet::query()
                ->where('id', $outletId)
                ->whereIn('area_id', $scope->areaIds())
                ->with('area:id,name')
                ->first();

            abort_unless($outlet, 404, 'Outlet tidak ditemukan atau bukan di area Anda.');
        }

        $allowedFields = OutletChangeRequestService::allowedFields();

        return view('asm.outlet-change-requests.create', [
            'outlet' => $outlet,
            'allowedFields' => $allowedFields,
            'fieldLabels' => OutletChangeRequest::FIELD_LABELS,
        ]);
    }

    /**
     * Simpan pengajuan perubahan outlet.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $scope = AsmScope::for($user);

        $validated = $request->validate([
            'outlet_id' => ['required', 'integer', 'exists:outlets,id'],
            'name' => ['nullable', 'string', 'max:255'],
            'owner_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'type' => ['nullable', 'string', 'in:toko,warung,minimarket,agen,lainnya'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'reason' => ['required', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ], [
            'photo.image' => 'Foto harus berupa gambar.',
            'photo.mimes' => 'Foto harus berformat JPG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 2 MB.',
            'outlet_id.required' => 'Outlet wajib dipilih.',
            'outlet_id.exists' => 'Outlet tidak ditemukan.',
            'reason.required' => 'Alasan wajib diisi.',
            'reason.max' => 'Alasan maksimal 500 karakter.',
        ]);

        $outlet = Outlet::query()
            ->where('id', $validated['outlet_id'])
            ->whereIn('area_id', $scope->areaIds())
            ->firstOrFail();

        try {
            $changeRequest = $this->service->submit(
                $outlet,
                $validated,
                $validated['reason'],
                $user,
                $request->file('photo')
            );

            return redirect()->route('asm.pengajuan.index', ['category' => 'outlet'])
                ->with('success', 'Pengajuan perubahan outlet berhasil dibuat dan menunggu persetujuan Master.');
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }
    }

    /**
     * Detail pengajuan perubahan outlet (hanya milik sendiri).
     */
    public function show(Request $request, OutletChangeRequest $changeRequest): View
    {
        $user = $request->user();

        // Hanya milik sendiri
        abort_unless($changeRequest->submitted_by === $user->id, 404);

        $changeRequest->load([
            'outlet' => fn ($q) => $q->withTrashed()->with('area:id,name'),
            'decider:id,name',
        ]);

        // Hitung baris perubahan
        $rows = [];
        $outlet = $changeRequest->outlet;
        $drifted = $changeRequest->driftedFields($outlet);
        foreach ($changeRequest->changeSet() as $field => $change) {
            $rows[] = [
                'field' => $field,
                'label' => OutletChangeRequest::fieldLabel($field),
                'old' => OutletChangeRequestService::normalize($field, $change['old'] ?? null),
                'current' => $outlet ? OutletChangeRequestService::normalize($field, $outlet->getAttribute($field)) : null,
                'new' => OutletChangeRequestService::normalize($field, $change['new'] ?? null),
                'drifted' => in_array($field, $drifted, true),
            ];
        }

        // Data lokasi untuk peta
        $value = fn (string $field, string $key) => $changeRequest->changeSet()[$field][$key] ?? ($outlet ? OutletChangeRequestService::normalize($field, $outlet->getAttribute($field)) : null);
        $location = $changeRequest->changesLocation() ? [
            'old' => ['lat' => $value('latitude', 'old'), 'lng' => $value('longitude', 'old')],
            'new' => ['lat' => $value('latitude', 'new'), 'lng' => $value('longitude', 'new')],
        ] : null;

        return view('asm.outlet-change-requests.show', [
            'changeRequest' => $changeRequest,
            'rows' => $rows,
            'location' => $location,
        ]);
    }

    /**
     * Batalkan pengajuan (hanya yang masih pending).
     */
    public function cancel(Request $request, OutletChangeRequest $changeRequest): RedirectResponse
    {
        $user = $request->user();

        // Hanya milik sendiri
        abort_unless($changeRequest->submitted_by === $user->id, 404);

        // Lock + cek ulang status: master bisa saja sedang menyetujui pengajuan yang sama.
        $cancelled = DB::transaction(function () use ($changeRequest) {
            $locked = OutletChangeRequest::query()->whereKey($changeRequest->id)->lockForUpdate()->first();
            if (! $locked || ! $locked->isPending()) {
                return false;
            }
            $locked->forceFill([
                'status' => RequestStatus::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            return true;
        });

        if (! $cancelled) {
            return back()->with('error', 'Hanya pengajuan yang masih menunggu yang bisa dibatalkan.');
        }
        app(\App\Services\ApprovalInboxService::class)->forgetMenuCount();

        return redirect()->route('asm.pengajuan.index')
            ->with('success', 'Pengajuan perubahan outlet berhasil dibatalkan.');
    }
}
