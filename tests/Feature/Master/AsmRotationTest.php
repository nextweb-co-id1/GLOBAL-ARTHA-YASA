<?php

namespace Tests\Feature\Master;

use App\Models\Area;
use App\Models\AsmAreaRotation;
use App\Models\User;
use Database\Factories\AsmAreaRotationFactory as F;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AsmRotationTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    private User $asm;

    private Area $area;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create(['username' => 'master']);
        $this->asm = User::factory()->asm()->create(['name' => 'Suwanto', 'username' => 'asm.suwanto']);
        $this->area = Area::factory()->create(['name' => 'Mojosari']);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
            'start_date' => F::day(0),
            'end_date' => '',
            'notes' => 'Rotasi awal tahun',
        ];
    }

    private function rotation(array $attributes = [], string $state = 'running'): AsmAreaRotation
    {
        return AsmAreaRotation::factory()->{$state}()->create($attributes + [
            'asm_id' => $this->asm->id,
            'area_id' => $this->area->id,
        ]);
    }

    // ---------------------------------------------------------------------
    // Akses
    // ---------------------------------------------------------------------

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonMasterRoles(): array
    {
        return ['asm' => ['asm'], 'sales' => ['sales'], 'logistik' => ['logistik']];
    }

    #[DataProvider('nonMasterRoles')]
    public function test_non_master_roles_get_forbidden(string $role): void
    {
        $user = User::factory()->create(['role' => $role]);
        $rotation = $this->rotation();

        $this->actingAs($user)->get('/master/asm-rotations')->assertForbidden();
        $this->actingAs($user)->get('/master/asm-rotations/create')->assertForbidden();
        $this->actingAs($user)->post('/master/asm-rotations', $this->payload())->assertForbidden();
        $this->actingAs($user)->get("/master/asm-rotations/{$rotation->id}/edit")->assertForbidden();
        $this->actingAs($user)->put("/master/asm-rotations/{$rotation->id}", $this->payload())->assertForbidden();
        $this->actingAs($user)->patch("/master/asm-rotations/{$rotation->id}/end")->assertForbidden();
        $this->actingAs($user)->delete("/master/asm-rotations/{$rotation->id}")->assertForbidden();

        $this->assertNull($rotation->fresh()->end_date);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/master/asm-rotations')->assertRedirect(route('login'));
    }

    public function test_sidebar_has_rotation_menu(): void
    {
        $this->actingAs($this->master)->get('/master/dashboard')
            ->assertOk()
            ->assertSeeInOrder(['Pengguna &amp; Wilayah', 'Penugasan', 'Rotasi Area ASM'], false)
            ->assertSee('href="'.route('master.asm-rotations.index').'"', false);
    }

    // ---------------------------------------------------------------------
    // Tambah
    // ---------------------------------------------------------------------

    public function test_master_can_create_rotation(): void
    {
        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.asm-rotations.index'))
            ->assertSessionHas('success', 'Rotasi Suwanto di area Mojosari berhasil disimpan.');

        $rotation = AsmAreaRotation::firstOrFail();
        $this->assertSame($this->asm->id, $rotation->asm_id);
        $this->assertSame($this->area->id, $rotation->area_id);
        $this->assertSame(F::day(0), $rotation->start_date->toDateString());
        $this->assertNull($rotation->end_date);
        $this->assertSame('Rotasi awal tahun', $rotation->notes);
        $this->assertSame($this->master->id, $rotation->created_by);
        $this->assertSame(AsmAreaRotation::STATUS_RUNNING, $rotation->status);
    }

    public function test_two_asms_can_hold_the_same_area_on_the_same_dates(): void
    {
        $budi = User::factory()->asm()->create(['name' => 'Budi']);
        $this->rotation(['start_date' => F::day(-10), 'end_date' => F::day(20)]);

        // Aturan 5a: satu area BOLEH dipegang lebih dari satu ASM di tanggal yang sama.
        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload(['asm_id' => $budi->id, 'start_date' => F::day(-10), 'end_date' => F::day(20)]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('master.asm-rotations.index'));

        $this->assertSame(2, AsmAreaRotation::where('area_id', $this->area->id)->running()->count());

        // Keduanya melihat data area itu lewat AsmScope.
        $this->assertSame([$this->area->id], \App\Support\AsmScope::for($this->asm->fresh())->areaIds());
        $this->assertSame([$this->area->id], \App\Support\AsmScope::for($budi->fresh())->areaIds());

        // Halaman Area menampilkan semua ASM aktif hari ini.
        $this->assertSame(['Budi', 'Suwanto'], $this->area->currentAsms()->pluck('users.name')->all());
        $this->actingAs($this->master)->get('/master/areas')
            ->assertOk()->assertSeeInOrder(['ASM aktif hari ini', 'Mojosari', 'Budi', 'Suwanto']);
    }

    public function test_same_asm_same_area_overlapping_dates_is_rejected(): void
    {
        $this->rotation(['start_date' => F::day(-10), 'end_date' => F::day(20)]);
        $msg = 'Suwanto sudah punya rotasi di area Mojosari pada '
            .AsmAreaRotation::formatDate(\Carbon\Carbon::parse(F::day(-10))).' – '.AsmAreaRotation::formatDate(\Carbon\Carbon::parse(F::day(20)))
            .'. Satu ASM tidak boleh punya dua rotasi di area yang sama dengan tanggal beririsan.';

        // Tambah: ASM sama + area sama + tanggal beririsan (batas: hari terakhir sama) ditolak.
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['start_date' => F::day(20), 'end_date' => F::day(40)]))
            ->assertRedirect('/master/asm-rotations/create')
            ->assertSessionHasErrors(['asm_id' => $msg]);

        // Tanpa tanggal selesai = beririsan dengan semua tanggal sesudahnya.
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['start_date' => F::day(-30), 'end_date' => '']))
            ->assertSessionHasErrors('asm_id');

        // Tepat setelahnya (tidak beririsan) diterima.
        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload(['start_date' => F::day(21), 'end_date' => F::day(40)]))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, AsmAreaRotation::count());

        // Ubah: memperpanjang rotasi baru ke belakang sampai beririsan ditolak.
        $second = AsmAreaRotation::latest('id')->first();
        $this->actingAs($this->master)->from("/master/asm-rotations/{$second->id}/edit")
            ->put("/master/asm-rotations/{$second->id}", $this->payload(['start_date' => F::day(15), 'end_date' => F::day(40)]))
            ->assertSessionHasErrors(['asm_id' => $msg]);
        $this->assertSame(F::day(21), $second->fresh()->start_date->toDateString());
    }

    public function test_same_asm_different_area_overlapping_dates_is_accepted(): void
    {
        $sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->rotation(['start_date' => F::day(-10), 'end_date' => null]);

        // Satu ASM boleh memegang beberapa area sekaligus (tanggal beririsan, area berbeda).
        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload(['area_id' => $sooko->id, 'start_date' => F::day(-10), 'end_date' => '']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Rotasi Suwanto di area Sooko berhasil disimpan.');

        $this->assertSame(['Mojosari', 'Sooko'], $this->asm->activeAreas()->orderBy('areas.name')->pluck('areas.name')->all());
        $this->assertEqualsCanonicalizing([$this->area->id, $sooko->id], \App\Support\AsmScope::for($this->asm->fresh())->areaIds());

        // Ubah ke area berbeda dengan tanggal beririsan juga diterima.
        $third = Area::factory()->create(['name' => 'Trowulan']);
        $sookoRotation = AsmAreaRotation::where('area_id', $sooko->id)->firstOrFail();
        $sookoRotation->update(['start_date' => F::day(5)]); // jadikan akan datang agar semua field bisa diubah
        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$sookoRotation->id}", $this->payload(['area_id' => $third->id, 'start_date' => F::day(5), 'end_date' => '']))
            ->assertSessionHasNoErrors();
        $this->assertSame($third->id, $sookoRotation->fresh()->area_id);
    }

    public function test_non_overlapping_rotation_for_same_asm_is_allowed(): void
    {
        $this->rotation(['start_date' => F::day(-60), 'end_date' => F::day(-1)]);

        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload(['start_date' => F::day(0)]))
            ->assertSessionHasNoErrors();

        $this->assertSame(2, AsmAreaRotation::count());
    }

    public function test_end_previous_option_ends_asm_running_rotation_in_same_area(): void
    {
        $old = $this->rotation(['start_date' => F::day(-30), 'end_date' => null]);

        $this->actingAs($this->master)
            ->post('/master/asm-rotations', $this->payload(['start_date' => F::day(7), 'end_previous' => '1']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Rotasi Suwanto di area Mojosari berhasil disimpan.');

        $old->refresh();
        $this->assertSame(F::day(6), $old->end_date->toDateString());
        $this->assertSame($this->master->id, $old->ended_by);
        $this->assertSame(2, AsmAreaRotation::count());
    }

    public function test_end_previous_cannot_cut_rotation_that_starts_later(): void
    {
        // Rotasi ASM ini di area ini yang mulai setelah tanggal mulai baru tidak bisa "dipotong".
        $this->rotation(['start_date' => F::day(10), 'end_date' => F::day(40)], 'scheduled');

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['start_date' => F::day(5), 'end_previous' => '1']))
            ->assertSessionHasErrors('asm_id');

        $this->assertSame(1, AsmAreaRotation::count());
    }

    public function test_asm_can_hold_different_areas_in_different_periods(): void
    {
        $sooko = Area::factory()->create(['name' => 'Sooko']);

        $this->actingAs($this->master)->post('/master/asm-rotations', $this->payload(['start_date' => F::day(-20), 'end_date' => F::day(-1)]))->assertSessionHasNoErrors();
        $this->actingAs($this->master)->post('/master/asm-rotations', $this->payload(['area_id' => $sooko->id]))->assertSessionHasNoErrors();

        $this->assertSame(['Sooko'], $this->asm->activeAreas()->pluck('areas.name')->all());
        $this->assertSame(['Suwanto'], $sooko->currentAsms()->pluck('users.name')->all());
        $this->assertSame([], $this->area->currentAsms()->pluck('users.name')->all());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidAsmStates(): array
    {
        return ['nonaktif' => ['inactive'], 'pending' => ['pending'], 'terhapus' => ['deleted'], 'bukan asm' => ['logistik']];
    }

    #[DataProvider('invalidAsmStates')]
    public function test_invalid_asm_cannot_be_selected(string $state): void
    {
        $asm = match ($state) {
            'inactive' => User::factory()->asm()->inactive()->create(),
            'pending' => User::factory()->asm()->pending()->create(),
            'deleted' => tap(User::factory()->asm()->create())->delete(),
            'logistik' => User::factory()->logistik()->create(),
        };

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['asm_id' => $asm->id]))
            ->assertSessionHasErrors(['asm_id' => 'ASM harus akun ASM yang aktif dan sudah disetujui.']);

        $this->assertSame(0, AsmAreaRotation::count());
        $this->actingAs($this->master)->get('/master/asm-rotations/create')
            ->assertDontSee('<option value="'.$asm->id.'"', false);
    }

    public function test_inactive_area_cannot_be_selected(): void
    {
        $inactive = Area::factory()->create(['name' => 'Area Tutup', 'is_active' => false]);

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['area_id' => $inactive->id]))
            ->assertSessionHasErrors(['area_id' => 'Area harus area yang aktif.']);

        $this->actingAs($this->master)->get('/master/asm-rotations/create')
            ->assertDontSee('Area Tutup');
    }

    public function test_validation_messages_are_in_indonesian(): void
    {
        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', [
                'asm_id' => '', 'area_id' => '', 'start_date' => '', 'end_date' => 'bukan-tanggal', 'notes' => str_repeat('a', 501),
            ])
            ->assertSessionHasErrors([
                'asm_id' => 'Pilih ASM.',
                'area_id' => 'Pilih area.',
                'start_date' => 'Tanggal mulai wajib diisi.',
                'end_date' => 'Format tanggal selesai tidak valid.',
                'notes' => 'Catatan maksimal 500 karakter.',
            ]);

        $this->actingAs($this->master)->from('/master/asm-rotations/create')
            ->post('/master/asm-rotations', $this->payload(['start_date' => F::day(5), 'end_date' => F::day(1)]))
            ->assertSessionHasErrors(['end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);
    }

    public function test_create_form_uses_searchable_selects_with_only_active_options(): void
    {
        $holder = User::factory()->asm()->create(['name' => 'Budi']);
        $this->rotation(['asm_id' => $holder->id, 'start_date' => F::day(-30)]);
        User::factory()->asm()->inactive()->create(['name' => 'Nonaktif Satu']);
        Area::factory()->create(['name' => 'Area Tutup', 'is_active' => false]);

        $response = $this->actingAs($this->master)->get('/master/asm-rotations/create?area_id='.$this->area->id);

        $response->assertOk()
            ->assertSeeInOrder(['PENUGASAN', 'Tambah Rotasi', 'Kembali ke daftar', 'Data rotasi'])
            ->assertSee('Kosongkan jika belum ditentukan.')
            ->assertDontSee('Nonaktif Satu')
            ->assertDontSee('Area Tutup');

        // ASM & Area = <x-searchable-select>; area dari ?area_id= tampil terpilih.
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/<input type="hidden"[^>]*name="asm_id"[^>]*data-searchable-select/s', $html);
        $this->assertMatchesRegularExpression('/<input type="hidden"[^>]*name="area_id"[^>]*value="'.$this->area->id.'"[^>]*data-searchable-select/s', $html);

        $response->assertViewHas('areaHolders', fn ($h) => $h[$this->area->id][0]['asm'] === 'Budi');
        $response->assertViewHas('asmRotations', fn ($a) => $a[$holder->id][0]['area'] === 'Mojosari' && ! isset($a[$this->asm->id]));
        $response->assertViewHas('asmOptions', fn ($o) => array_key_exists((string) $this->asm->id, $o));
    }

    // ---------------------------------------------------------------------
    // Ubah
    // ---------------------------------------------------------------------

    public function test_scheduled_rotation_can_change_all_fields(): void
    {
        $rotation = $this->rotation([], 'scheduled');
        $otherAsm = User::factory()->asm()->create(['name' => 'Budi']);
        $otherArea = Area::factory()->create(['name' => 'Sooko']);

        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", [
                'asm_id' => $otherAsm->id, 'area_id' => $otherArea->id,
                'start_date' => F::day(20), 'end_date' => F::day(50), 'notes' => 'Diundur',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Rotasi Budi di area Sooko berhasil disimpan.');

        $rotation->refresh();
        $this->assertSame([$otherAsm->id, $otherArea->id, F::day(20), F::day(50), 'Diundur'], [
            $rotation->asm_id, $rotation->area_id, $rotation->start_date->toDateString(), $rotation->end_date->toDateString(), $rotation->notes,
        ]);
    }

    public function test_update_rejects_asm_overlap_but_ignores_itself(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(10), 'end_date' => F::day(40)], 'scheduled');
        $this->rotation(['start_date' => F::day(50), 'end_date' => null], 'scheduled'); // ASM & area sama, sesudahnya

        // Edit tanpa mengubah tanggal (periode "beririsan" dengan dirinya sendiri) boleh.
        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(10), 'end_date' => F::day(40), 'notes' => 'Ok']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Ok', $rotation->fresh()->notes);

        // Memperpanjang sampai beririsan dengan rotasi ASM & area yang sama ditolak.
        $this->actingAs($this->master)->from("/master/asm-rotations/{$rotation->id}/edit")
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(10), 'end_date' => F::day(60)]))
            ->assertSessionHasErrors(['asm_id']);
        $this->assertSame(F::day(40), $rotation->fresh()->end_date->toDateString());

        // ASM lain di area & tanggal yang sama tetap boleh (aturan 5a).
        $budi = User::factory()->asm()->create();
        $this->rotation(['asm_id' => $budi->id, 'start_date' => F::day(10), 'end_date' => F::day(40)], 'scheduled');
        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(12), 'end_date' => F::day(40)]))
            ->assertSessionHasNoErrors();
    }

    public function test_running_rotation_end_date_cannot_overlap_asm_next_rotation_in_same_area(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(-10), 'end_date' => F::day(5)]);
        $this->rotation(['start_date' => F::day(10), 'end_date' => null], 'scheduled');
        // Rotasi ASM ini di area lain tidak membatasi.
        $this->rotation(['area_id' => Area::factory()->create()->id, 'start_date' => F::day(6), 'end_date' => null], 'scheduled');

        $this->actingAs($this->master)->from("/master/asm-rotations/{$rotation->id}/edit")
            ->put("/master/asm-rotations/{$rotation->id}", ['end_date' => F::day(15)])
            ->assertSessionHasErrors('end_date');

        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", ['end_date' => F::day(9)])
            ->assertSessionHasNoErrors();
    }

    public function test_running_rotation_can_only_change_end_date_and_notes(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(-30), 'end_date' => null]);
        $otherAsm = User::factory()->asm()->create();
        $otherArea = Area::factory()->create();

        $this->actingAs($this->master)->get("/master/asm-rotations/{$rotation->id}/edit")
            ->assertOk()
            ->assertSee('Rotasi sedang berjalan: hanya tanggal selesai dan catatan yang bisa diubah.')
            ->assertDontSee('name="asm_id"', false)
            ->assertDontSee('name="area_id"', false)
            ->assertDontSee('name="start_date"', false)
            ->assertSee('name="end_date"', false)
            ->assertSee('name="notes"', false);

        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", [
                'asm_id' => $otherAsm->id, 'area_id' => $otherArea->id, 'start_date' => F::day(-5),
                'end_date' => F::day(30), 'notes' => 'Diperpanjang',
            ])
            ->assertSessionHasNoErrors();

        $rotation->refresh();
        $this->assertSame($this->asm->id, $rotation->asm_id);
        $this->assertSame($this->area->id, $rotation->area_id);
        $this->assertSame(F::day(-30), $rotation->start_date->toDateString());
        $this->assertSame(F::day(30), $rotation->end_date->toDateString());
        $this->assertSame('Diperpanjang', $rotation->notes);

        // Tanggal selesai sebelum tanggal mulai ditolak.
        $this->actingAs($this->master)->from("/master/asm-rotations/{$rotation->id}/edit")
            ->put("/master/asm-rotations/{$rotation->id}", ['end_date' => F::day(-40)])
            ->assertSessionHasErrors('end_date');
    }

    public function test_finished_rotation_can_be_edited_with_rules_still_applied(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(-90), 'end_date' => F::day(-60)], 'finished');
        $this->rotation(['start_date' => F::day(-50), 'end_date' => F::day(-20)], 'finished'); // ASM & area sama

        $this->actingAs($this->master)->get("/master/asm-rotations/{$rotation->id}/edit")
            ->assertOk()
            ->assertSee('Rotasi ini sudah selesai dan dipakai pada riwayat laporan.');

        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(-95), 'end_date' => F::day(-60), 'notes' => 'Koreksi']))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');
        $this->assertSame([F::day(-95), 'Koreksi'], [$rotation->fresh()->start_date->toDateString(), $rotation->fresh()->notes]);

        // Validasi tanggal tetap berlaku.
        $this->actingAs($this->master)->from("/master/asm-rotations/{$rotation->id}/edit")
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(-60), 'end_date' => F::day(-90)]))
            ->assertSessionHasErrors(['end_date' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.']);

        // Aturan 5b tetap berlaku.
        $this->actingAs($this->master)->from("/master/asm-rotations/{$rotation->id}/edit")
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(-90), 'end_date' => F::day(-40)]))
            ->assertSessionHasErrors('asm_id');

        // ASM rotasi lama yang kini nonaktif tetap bisa disimpan (mis. ubah catatan) ...
        $this->asm->update(['is_active' => false]);
        $this->actingAs($this->master)
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['start_date' => F::day(-95), 'end_date' => F::day(-60), 'notes' => 'Catatan baru']))
            ->assertSessionHasNoErrors();
        // ... tetapi memilih ASM nonaktif lain ditolak.
        $other = User::factory()->asm()->inactive()->create();
        $this->actingAs($this->master)->from("/master/asm-rotations/{$rotation->id}/edit")
            ->put("/master/asm-rotations/{$rotation->id}", $this->payload(['asm_id' => $other->id, 'start_date' => F::day(-95), 'end_date' => F::day(-60)]))
            ->assertSessionHasErrors(['asm_id' => 'ASM harus akun ASM yang aktif dan sudah disetujui.']);

        // Rotasi selesai tidak bisa "diakhiri".
        $this->actingAs($this->master)->from('/master/asm-rotations?status=selesai')
            ->patch("/master/asm-rotations/{$rotation->id}/end")
            ->assertSessionHas('error', 'Hanya rotasi yang sedang berjalan yang bisa diakhiri.');
    }

    // ---------------------------------------------------------------------
    // Hapus & akhiri
    // ---------------------------------------------------------------------

    public function test_any_rotation_can_be_soft_deleted(): void
    {
        $finished = $this->rotation(['start_date' => F::day(-90), 'end_date' => F::day(-60)], 'finished');
        $running = $this->rotation(['start_date' => F::day(-5), 'end_date' => F::day(5)]);
        $scheduled = $this->rotation(['start_date' => F::day(10), 'end_date' => null], 'scheduled');

        // Dialog konfirmasi menjelaskan dampaknya per status.
        $this->actingAs($this->master)->get('/master/asm-rotations')
            ->assertSee('Rotasi ini sudah selesai dan dipakai pada riwayat laporan. Yakin ingin menghapus?')
            ->assertSee('Rotasi ini sedang berjalan.');

        $this->assertSame([$this->area->id], \App\Support\AsmScope::for($this->asm->fresh())->areaIds());

        foreach ([$finished, $running, $scheduled] as $rotation) {
            $this->actingAs($this->master)->from('/master/asm-rotations')
                ->delete("/master/asm-rotations/{$rotation->id}")
                ->assertRedirect('/master/asm-rotations')
                ->assertSessionHas('success', 'Rotasi Suwanto di area Mojosari berhasil dihapus.');
            $this->assertSoftDeleted($rotation);
        }

        // Tidak tampil di daftar, tidak dipakai AsmScope, masih ada di database.
        $this->assertSame(0, AsmAreaRotation::count());
        $this->assertSame(3, AsmAreaRotation::withTrashed()->count());
        $this->assertSame([], \App\Support\AsmScope::for($this->asm->fresh())->areaIds());
        $this->assertSame([], $this->area->currentAsms()->pluck('users.id')->all());
        $this->actingAs($this->master)->get('/master/asm-rotations')->assertSee('Belum ada rotasi area.');
        $this->actingAs($this->master)->get("/master/asm-rotations/{$running->id}/edit")->assertNotFound();

        // Rotasi terhapus tidak dihitung bentrok.
        $this->actingAs($this->master)->post('/master/asm-rotations', $this->payload(['start_date' => F::day(-5)]))
            ->assertSessionHasNoErrors();
    }

    public function test_running_rotation_can_be_ended(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(-30), 'end_date' => null]);

        // Default: hari ini.
        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->patch("/master/asm-rotations/{$rotation->id}/end")
            ->assertRedirect('/master/asm-rotations')
            ->assertSessionHas('success', 'Rotasi Suwanto di area Mojosari berhasil diakhiri.');

        $rotation->refresh();
        $this->assertSame(F::day(0), $rotation->end_date->toDateString());
        $this->assertSame($this->master->id, $rotation->ended_by);
        // Berakhir hari ini = masih berjalan sampai akhir hari ini.
        $this->assertSame(AsmAreaRotation::STATUS_RUNNING, $rotation->status);
    }

    public function test_end_date_must_be_between_start_and_today(): void
    {
        $rotation = $this->rotation(['start_date' => F::day(-10), 'end_date' => null]);

        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->patch("/master/asm-rotations/{$rotation->id}/end", ['end_date' => F::day(1)])
            ->assertSessionHas('error', 'Tanggal selesai tidak boleh setelah hari ini.');

        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->patch("/master/asm-rotations/{$rotation->id}/end", ['end_date' => F::day(-11)])
            ->assertSessionHas('error', 'Tanggal selesai tidak boleh sebelum tanggal mulai ('.AsmAreaRotation::formatDate($rotation->start_date).').');

        $this->assertNull($rotation->fresh()->end_date);

        $this->actingAs($this->master)->from('/master/asm-rotations')
            ->patch("/master/asm-rotations/{$rotation->id}/end", ['end_date' => F::day(-3)])
            ->assertSessionHas('success');

        $this->assertSame(F::day(-3), $rotation->fresh()->end_date->toDateString());
        $this->assertSame(AsmAreaRotation::STATUS_FINISHED, $rotation->fresh()->status);
    }

    // ---------------------------------------------------------------------
    // Status, durasi, scope
    // ---------------------------------------------------------------------

    public function test_status_is_computed_from_dates(): void
    {
        $make = fn (?int $start, ?int $end) => new AsmAreaRotation([
            'start_date' => F::day($start), 'end_date' => $end === null ? null : F::day($end),
        ]);

        $this->assertSame('terjadwal', $make(1, null)->status);
        $this->assertSame('Akan datang', $make(1, 5)->status_label);
        $this->assertSame('berjalan', $make(0, null)->status);
        $this->assertSame('berjalan', $make(-5, 0)->status);
        $this->assertSame('berjalan', $make(-5, 5)->status);
        $this->assertSame('selesai', $make(-5, -1)->status);
        $this->assertSame('Selesai', $make(-5, -1)->status_label);

        // Scope sejalan dengan accessor.
        $running = $this->rotation(['start_date' => F::day(-5), 'end_date' => F::day(0)]);
        $scheduled = $this->rotation(['start_date' => F::day(1), 'end_date' => F::day(9)], 'scheduled');
        $finished = $this->rotation(['start_date' => F::day(-30), 'end_date' => F::day(-6)], 'finished');

        $this->assertSame([$running->id], AsmAreaRotation::running()->pluck('id')->all());
        $this->assertSame([$scheduled->id], AsmAreaRotation::scheduled()->pluck('id')->all());
        $this->assertSame([$finished->id], AsmAreaRotation::finished()->pluck('id')->all());
    }

    public function test_status_boundaries_follow_jakarta_today(): void
    {
        // 23.30 WIB tanggal 10 = masih 16.30 UTC tanggal 10; 00.30 WIB tanggal 11 = 17.30 UTC tanggal 10.
        \Illuminate\Support\Carbon::setTestNow(\Carbon\CarbonImmutable::parse('2026-12-10 23:30', 'Asia/Jakarta'));
        try {
            $endsToday = $this->rotation(['start_date' => '2026-12-01', 'end_date' => '2026-12-10']);
            $startsTomorrow = $this->rotation(['area_id' => Area::factory()->create()->id, 'start_date' => '2026-12-11', 'end_date' => null], 'scheduled');

            $this->assertSame('berjalan', $endsToday->fresh()->status);   // selesai hari ini = masih Berjalan
            $this->assertSame('terjadwal', $startsTomorrow->fresh()->status); // mulai besok = Akan datang
            $this->assertSame([$this->area->id], \App\Support\AsmScope::for($this->asm->fresh())->areaIds());

            $this->actingAs($this->master)->get('/master/asm-rotations?status=berjalan')
                ->assertViewHas('rotations', fn ($p) => collect($p->items())->pluck('id')->all() === [$endsToday->id]);

            // Lewat tengah malam WIB (UTC masih tanggal 10): rotasi pertama Selesai, kedua Berjalan.
            \Illuminate\Support\Carbon::setTestNow(\Carbon\CarbonImmutable::parse('2026-12-11 00:30', 'Asia/Jakarta'));
            $this->assertSame('selesai', $endsToday->fresh()->status);
            $this->assertSame('berjalan', $startsTomorrow->fresh()->status);
            $this->assertSame([$startsTomorrow->area_id], \App\Support\AsmScope::for($this->asm->fresh())->areaIds());
        } finally {
            \Illuminate\Support\Carbon::setTestNow();
        }
    }

    public function test_duration_and_period_labels(): void
    {
        $r = new AsmAreaRotation(['start_date' => '2026-11-01', 'end_date' => '2027-01-31']);
        $this->assertSame('3 bulan', $r->duration_label);
        $this->assertSame('1 Nov 2026 – 31 Jan 2027', $r->period_label);

        $r = new AsmAreaRotation(['start_date' => '2026-11-01', 'end_date' => '2027-02-12']);
        $this->assertSame('3 bulan 12 hari', $r->duration_label);

        $r = new AsmAreaRotation(['start_date' => '2026-11-01', 'end_date' => '2026-11-01']);
        $this->assertSame('1 hari', $r->duration_label);

        $r = new AsmAreaRotation(['start_date' => '2026-11-01', 'end_date' => null]);
        $this->assertSame('Sejak 1 Nov 2026', $r->duration_label);
        $this->assertSame('1 Nov 2026 – sekarang', $r->period_label);
    }

    // ---------------------------------------------------------------------
    // Halaman daftar
    // ---------------------------------------------------------------------

    public function test_index_shows_stats_alert_and_default_order(): void
    {
        $sooko = Area::factory()->create(['name' => 'Sooko']);
        Area::factory()->create(['name' => 'Area Tutup', 'is_active' => false]);
        $budi = User::factory()->asm()->create(['name' => 'Budi Santoso', 'username' => 'budi.s']);

        $running = $this->rotation(['start_date' => F::day(-10), 'notes' => 'Catatan panjang untuk rotasi berjalan']); // Mojosari, berjalan
        $scheduled = $this->rotation(['asm_id' => $budi->id, 'area_id' => $sooko->id], 'scheduled');                   // Sooko, akan datang
        $old = $this->rotation(['area_id' => $sooko->id, 'start_date' => F::day(-90), 'end_date' => F::day(-60)]);      // selesai lama
        $recent = $this->rotation(['area_id' => $sooko->id, 'start_date' => F::day(-50), 'end_date' => F::day(-20)]);   // selesai terbaru

        $response = $this->actingAs($this->master)->get('/master/asm-rotations');

        $response->assertOk()
            ->assertSeeInOrder(['PENUGASAN', 'Rotasi Area ASM', 'Atur area kerja tiap Area Sales Manager per periode.', 'Tambah Rotasi'])
            ->assertViewHas('stats', ['running' => 1, 'scheduled' => 1, 'finished' => 2, 'uncovered' => 1, 'areas' => 2])
            ->assertSeeInOrder(['Rotasi Berjalan Hari Ini', '1', 'Akan Datang', '1', 'Selesai', '2', 'Area Tanpa ASM Hari Ini', '1'])
            ->assertSee('1 area belum punya ASM hari ini: Sooko.')
            ->assertSee('4 rotasi ditemukan')
            ->assertSee('Menampilkan 1–4 dari 4 rotasi')
            ->assertSee('title="Catatan panjang untuk rotasi berjalan"', false)
            ->assertDontSee('Atur ulang') // tanpa filter aktif
            ->assertViewHas('rotations', fn ($p) => $p instanceof \Illuminate\Pagination\LengthAwarePaginator);

        // Urutan default: Berjalan, Akan datang, lalu Selesai (terbaru dulu).
        $response->assertViewHas('rotations', fn ($p) => collect($p->items())->pluck('id')->all()
            === [$running->id, $scheduled->id, $recent->id, $old->id]);
    }

    public function test_area_with_deactivated_asm_counts_as_uncovered(): void
    {
        $this->rotation();
        $this->asm->update(['is_active' => false]);

        $this->actingAs($this->master)->get('/master/asm-rotations')
            ->assertViewHas('stats', fn ($s) => $s['uncovered'] === 1)
            ->assertSee('1 area belum punya ASM hari ini: Mojosari.');
    }

    public function test_empty_state(): void
    {
        $this->actingAs($this->master)->get('/master/asm-rotations')
            ->assertOk()
            ->assertSee('Belum ada rotasi area.');
    }

    // ---------------------------------------------------------------------
    // Integrasi halaman Pengguna
    // ---------------------------------------------------------------------

    public function test_user_detail_shows_active_rotation_areas(): void
    {
        $this->rotation();
        $this->rotation(['area_id' => Area::factory()->create(['name' => 'Lama'])->id], 'finished');

        $this->actingAs($this->master)->get("/master/users/{$this->asm->id}")
            ->assertOk()
            ->assertSeeInOrder(['Data kepegawaian', 'Area aktif (rotasi)', 'Mojosari'])
            ->assertDontSee('Lama');

        $idle = User::factory()->asm()->create();
        $this->actingAs($this->master)->get("/master/users/{$idle->id}")
            ->assertSeeInOrder(['Area aktif (rotasi)', '-']);
    }
}
