<?php

namespace App\Models;

use App\Observers\UserObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

#[ObservedBy(UserObserver::class)]
class User extends Authenticatable
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable, SoftDeletes;

    /**
     * Format username: 4–30 karakter, huruf kecil, angka, titik, dan underscore.
     */
    public const USERNAME_REGEX = '/^[a-z0-9._]{4,30}$/';

    public const ROLE_MASTER = 'master';

    public const ROLE_ASM = 'asm';

    public const ROLE_SALES = 'sales';

    public const ROLE_LOGISTIK = 'logistik';

    /**
     * Daftar role beserta label tampilannya.
     */
    public const ROLES = [
        self::ROLE_MASTER => 'Master',
        self::ROLE_ASM => 'ASM',
        self::ROLE_SALES => 'Sales',
        self::ROLE_LOGISTIK => 'Logistik',
    ];

    /**
     * Nama lengkap role, mis. untuk halaman detail.
     */
    public const ROLE_NAMES = [
        self::ROLE_MASTER => 'Master',
        self::ROLE_ASM => 'Area Sales Manager',
        self::ROLE_SALES => 'Sales',
        self::ROLE_LOGISTIK => 'Logistik',
    ];

    /**
     * Role yang dikelola (dibuat, dilihat, diubah, dihapus) lewat halaman Pengguna master.
     * Akun master tidak termasuk. Akun Sales juga tidak: Sales dibuat oleh ASM dan
     * disetujui Master lewat halaman Approval (dibuat terpisah).
     */
    public const MANAGEABLE_ROLES = [self::ROLE_ASM, self::ROLE_LOGISTIK];

    /**
     * Jabatan default bila kolom jabatan dikosongkan.
     */
    public const DEFAULT_POSITIONS = [
        self::ROLE_ASM => 'Area Sales Manager',
        self::ROLE_SALES => 'Sales',
        self::ROLE_LOGISTIK => 'Staff Logistik',
    ];

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    /**
     * Status approval beserta labelnya.
     */
    public const APPROVAL_STATUSES = [
        self::APPROVAL_APPROVED => 'Disetujui',
        self::APPROVAL_PENDING => 'Menunggu approval',
        self::APPROVAL_REJECTED => 'Ditolak',
    ];

    /**
     * Format nomor HP Indonesia setelah dinormalisasi (tanpa spasi/tanda hubung):
     * diawali 08 atau +62, total 10–15 digit.
     */
    public const PHONE_REGEX = '/^(?:08\d{8,13}|\+62\d{8,13})$/';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'username',
        'password',
        'role',
        'asm_id',
        'phone',
        'is_active',
        'email',
        'nickname',
        'area_id',
        'joined_at',
        'position',
        'nik',
        'bni_account_number',
        'payment_provider',
        'payment_provider_other',
        'account_holder_name',
        'approval_status',
        'approved_by',
        'approved_at',
        'rejection_note',
        'created_by',
    ];

    /**
     * Nilai default model baru (sama dengan default kolom di database).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'approval_status' => self::APPROVAL_APPROVED,
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'nik',
        'nik_hash',
        'bni_account_number',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'is_active' => 'boolean',
            'joined_at' => 'date',
            'approved_at' => 'datetime',
            'last_login_at' => 'datetime',
            // Data sensitif: disimpan terenkripsi (APP_KEY). nik_hash diisi oleh UserObserver.
            'nik' => 'encrypted',
            'bni_account_number' => 'encrypted',
        ];
    }

    /**
     * Username selalu disimpan dalam huruf kecil tanpa spasi di awal/akhir.
     */
    protected function username(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => $value === null ? null : Str::lower(trim($value)),
        );
    }

    /**
     * NIK yang disamarkan: 4 digit awal + 8 bintik + 4 digit akhir, mis. "3516••••••••0012".
     */
    protected function nikMasked(): Attribute
    {
        return Attribute::get(function () {
            $nik = (string) $this->nik;

            return $nik === '' ? null : substr($nik, 0, 4).str_repeat('•', 8).substr($nik, -4);
        });
    }

    /**
     * Daftar bank & e-wallet (config/payment_providers.php): kode => [label, type, digits?].
     *
     * @return array<string, array{label: string, type: string, digits?: array{0: int, 1: int}}>
     */
    public static function paymentProviders(): array
    {
        return config('payment_providers', []);
    }

    /** Nama bank / e-wallet untuk ditampilkan, mis. "BCA", "DANA", atau nama yang diketik ("Lainnya"). */
    protected function paymentProviderLabel(): Attribute
    {
        return Attribute::get(function () {
            $code = $this->payment_provider;
            if (blank($code)) {
                // Data lama tanpa jenis: nomor yang ada adalah BNI.
                return filled($this->bni_account_number) ? 'BNI' : null;
            }
            if ($code === 'lainnya') {
                return $this->payment_provider_other ?: 'Lainnya';
            }

            return self::paymentProviders()[$code]['label'] ?? strtoupper($code);
        });
    }

    /** "bank" | "ewallet" | "other" | null. */
    protected function paymentProviderType(): Attribute
    {
        return Attribute::get(fn () => self::paymentProviders()[$this->payment_provider ?: 'bni']['type'] ?? null);
    }

    /**
     * Nomor rekening / akun e-wallet yang disamarkan: bintik + 4 karakter terakhir, mis. "••••••7890".
     * (Nama kolom bni_account_number historis; isinya nomor untuk bank / e-wallet mana pun.)
     */
    protected function bniAccountMasked(): Attribute
    {
        return Attribute::get(function () {
            $account = (string) $this->bni_account_number;

            return $account === '' ? null : str_repeat('•', 6).substr($account, -4);
        });
    }

    /**
     * Hash SHA-256 NIK untuk cek duplikat (kolom nik terenkripsi tidak bisa dicek unik).
     */
    public static function hashNik(?string $nik): ?string
    {
        return $nik === null || $nik === '' ? null : hash('sha256', $nik);
    }

    /**
     * Atasan (ASM) dari akun Sales.
     */
    public function asm(): BelongsTo
    {
        return $this->belongsTo(self::class, 'asm_id');
    }

    /**
     * Akun Sales yang berada di bawah ASM ini.
     */
    public function sales(): HasMany
    {
        return $this->hasMany(self::class, 'asm_id');
    }

    /**
     * Master yang menyetujui akun ini.
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(self::class, 'approved_by')->withTrashed();
    }

    /**
     * Akun yang membuat akun ini (untuk Sales: ASM pembuatnya).
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(self::class, 'created_by')->withTrashed();
    }

    /**
     * Akun yang benar-benar bisa dipakai: aktif dan sudah disetujui
     * (akun terhapus sudah tersaring oleh SoftDeletes).
     */
    public function scopeOperational(Builder $query): void
    {
        $query->where('is_active', true)->where('approval_status', self::APPROVAL_APPROVED);
    }

    /**
     * Rotasi area milik ASM ini (semua periode).
     */
    public function asmRotations(): HasMany
    {
        return $this->hasMany(AsmAreaRotation::class, 'asm_id');
    }

    /**
     * Area yang dipegang ASM ini hari ini (dari rotasi yang berjalan).
     */
    public function activeAreas(): BelongsToMany
    {
        $today = AsmAreaRotation::today();

        // Tabel pivot tidak memakai SoftDeletes model, jadi rotasi terhapus disaring manual.
        return $this->belongsToMany(Area::class, 'asm_area_rotations', 'asm_id', 'area_id')
            ->whereNull('asm_area_rotations.deleted_at')
            ->whereDate('asm_area_rotations.start_date', '<=', $today)
            ->where(fn ($q) => $q->whereNull('asm_area_rotations.end_date')
                ->orWhereDate('asm_area_rotations.end_date', '>=', $today))
            ->withPivot(['start_date', 'end_date']);
    }

    /**
     * Task kunjungan harian milik akun ini (sebagai sales).
     */
    public function dailyTasks(): HasMany
    {
        return $this->hasMany(DailyTask::class, 'sales_id');
    }

    /**
     * Absensi harian akun ini (ASM/Sales).
     */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /**
     * Pengajuan cuti / sakit / izin akun ini.
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * Area kerja pengguna.
     */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /**
     * Rotasi area milik sales ini (semua periode), diatur ASM lewat Rotasi Area Sales.
     */
    public function salesRotations(): HasMany
    {
        return $this->hasMany(SalesAreaRotation::class, 'sales_id');
    }

    /**
     * Area kerja hari ini: area dari rotasi sales yang BERJALAN hari ini (WIB; bila ada
     * lebih dari satu, yang mulainya paling akhir). Tanpa rotasi berjalan -> area tugas (area_id).
     */
    public function currentArea(): ?Area
    {
        $rotation = $this->salesRotations()
            ->running()
            ->with('area')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->first();

        return $rotation?->area ?? $this->area;
    }

    /**
     * Inisial untuk avatar, mis. "Master" -> "MA", "Budi Santoso" -> "BS".
     */
    public function initials(): string
    {
        $words = preg_split('/\s+/', trim((string) $this->name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $initials = count($words) >= 2
            ? mb_substr($words[0], 0, 1).mb_substr($words[1], 0, 1)
            : mb_substr($words[0] ?? '?', 0, 2);

        return mb_strtoupper($initials);
    }

    public function isMaster(): bool
    {
        return $this->role === self::ROLE_MASTER;
    }

    public function isAsm(): bool
    {
        return $this->role === self::ROLE_ASM;
    }

    public function isSales(): bool
    {
        return $this->role === self::ROLE_SALES;
    }

    public function isLogistik(): bool
    {
        return $this->role === self::ROLE_LOGISTIK;
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVAL_APPROVED;
    }

    public function isPendingApproval(): bool
    {
        return $this->approval_status === self::APPROVAL_PENDING;
    }

    public function isRejected(): bool
    {
        return $this->approval_status === self::APPROVAL_REJECTED;
    }

    /**
     * Label role untuk ditampilkan, mis. "ASM".
     */
    public function roleLabel(): string
    {
        return self::ROLES[$this->role] ?? ucfirst((string) $this->role);
    }

    /**
     * Nama role lengkap, mis. "Area Sales Manager".
     */
    public function roleName(): string
    {
        return self::ROLE_NAMES[$this->role] ?? $this->roleLabel();
    }

    /**
     * Label status approval, mis. "Menunggu approval".
     */
    public function approvalLabel(): string
    {
        return self::APPROVAL_STATUSES[$this->approval_status] ?? (string) $this->approval_status;
    }

    /**
     * Halaman awal setelah login, sesuai role.
     */
    public function homeRoute(): string
    {
        return match (true) {
            $this->isMaster() => route('master.dashboard', absolute: false),
            $this->isAsm() => route('asm.dashboard', absolute: false),
            $this->isSales() => route('sales.dashboard', absolute: false),
            $this->isLogistik() => route('logistik.dashboard', absolute: false),
            default => route('dashboard', absolute: false),
        };
    }

    /**
     * Aturan validasi username untuk membuat/mengubah akun (dipakai oleh fitur
     * manajemen user oleh Master).
     *
     * @return array<int, mixed>
     */
    public static function usernameRules(?int $ignoreId = null): array
    {
        return [
            'required',
            'string',
            'min:4',
            'max:30',
            'regex:'.self::USERNAME_REGEX,
            // Rule::unique memeriksa tabel langsung, jadi username akun yang di-soft delete
            // tetap dianggap terpakai (tidak bentrok bila akun itu dipulihkan).
            Rule::unique(self::class, 'username')->ignore($ignoreId),
        ];
    }
}
