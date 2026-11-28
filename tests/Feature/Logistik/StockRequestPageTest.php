<?php

namespace Tests\Feature\Logistik;

use App\Enums\StockMovementType;
use App\Models\Area;
use App\Models\Product;
use App\Models\StockRequest;
use App\Models\User;
use App\Services\ApprovalInboxService;
use App\Services\StockRequestService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Panel Logistik: Stok Produk, Input Stok, Edit Stok (pengajuan -> approval Master). */
class StockRequestPageTest extends TestCase
{
    use RefreshDatabase;

    private User $logistik;

    private User $master;

    private Area $kota;

    private Area $sooko;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->master = User::factory()->master()->create();
        $this->logistik = User::factory()->logistik()->create(['name' => 'Budi Gudang']);
        $this->kota = Area::factory()->create(['name' => 'Kota Mojokerto']);
        $this->sooko = Area::factory()->create(['name' => 'Sooko']);
        $this->teh = Product::factory()->create(['name' => 'Teh Botol', 'min_stock' => 10]);
        app(StockService::class)->apply($this->teh, $this->kota, 40, StockMovementType::StokMasuk, 'awal', null, $this->logistik);
    }

    private function inputPayload(array $override = []): array
    {
        return array_merge([
            'product_id' => $this->teh->id,
            'area_id' => $this->kota->id,
            'quantity' => 24,
            'reason' => 'Kiriman pabrik SJ-001',
        ], $override);
    }

    public function test_other_roles_cannot_open_logistik_pages(): void
    {
        foreach ([User::factory()->master()->create(), User::factory()->asm()->create(), User::factory()->create(['role' => 'sales'])] as $user) {
            $this->actingAs($user)->get(route('logistik.stock-inputs.index'))->assertForbidden();
        }
    }

    public function test_menu_and_stock_page_show_stock_per_area(): void
    {
        $this->actingAs($this->logistik)
            ->get(route('logistik.stocks.index', ['area' => $this->kota->id]))
            ->assertOk()
            ->assertSee('Teh Botol')
            ->assertSee('Input Stok')
            ->assertSee('Edit Stok')
            ->assertSee('Input SKU')
            ->assertSee('Riwayat Approval')
            ->assertSeeInOrder(['Teh Botol', '40', 'Aman']);

        // Area tanpa stok = Habis.
        $this->actingAs($this->logistik)
            ->get(route('logistik.stocks.index', ['area' => $this->sooko->id, 'stock' => 'habis']))
            ->assertOk()->assertSee('Teh Botol');
    }

    public function test_dashboard_shows_summary(): void
    {
        $this->actingAs($this->logistik)->get(route('logistik.dashboard'))
            ->assertOk()
            ->assertSee('Halo, ')
            ->assertSee('Stok perlu perhatian')
            // Sooko belum punya stok -> perlu perhatian (Habis).
            ->assertSee('Teh Botol');
    }

    public function test_submit_stock_input_creates_pending_request_and_master_approval_adds_stock(): void
    {
        $this->actingAs($this->logistik)
            ->get(route('logistik.stock-inputs.create', ['product' => $this->teh->id, 'area' => $this->kota->id]))
            ->assertOk()
            ->assertSee('value="'.$this->teh->id.'" selected', false);

        $response = $this->actingAs($this->logistik)->post(route('logistik.stock-inputs.store'), $this->inputPayload([
            'attachment' => UploadedFile::fake()->create('surat-jalan.pdf', 120, 'application/pdf'),
        ]));

        $request = StockRequest::sole();
        $response->assertRedirect(route('logistik.stock-inputs.show', $request));
        $this->assertTrue($request->isPending());
        $this->assertSame(40, $request->stock_at_request);
        $this->assertSame($this->logistik->id, $request->submitted_by);
        Storage::disk('public')->assertExists($request->attachment_path);
        // Stok belum berubah sebelum disetujui.
        $this->assertSame(40, StockRequestService::currentStock($this->teh->id, $this->kota->id));

        app(ApprovalInboxService::class)->decide('stock_input', $request->id, $this->master, 'approved');

        $this->assertSame(64, StockRequestService::currentStock($this->teh->id, $this->kota->id));
        $this->actingAs($this->logistik)->get(route('logistik.stock-inputs.show', $request))
            ->assertOk()->assertSee('Disetujui')->assertDontSee('Batalkan pengajuan');
    }

    public function test_duplicate_pending_and_invalid_quantity_are_rejected(): void
    {
        $this->actingAs($this->logistik)->post(route('logistik.stock-inputs.store'), $this->inputPayload())->assertRedirect();

        $this->actingAs($this->logistik)->from(route('logistik.stock-inputs.create'))
            ->post(route('logistik.stock-inputs.store'), $this->inputPayload())
            ->assertSessionHasErrors('product_id');

        $this->actingAs($this->logistik)->from(route('logistik.stock-inputs.create'))
            ->post(route('logistik.stock-inputs.store'), $this->inputPayload(['area_id' => $this->sooko->id, 'quantity' => 0]))
            ->assertSessionHasErrors('quantity');

        // Edit stok ke angka yang sama dengan stok sekarang ditolak.
        $this->actingAs($this->logistik)->from(route('logistik.stock-edits.create'))
            ->post(route('logistik.stock-edits.store'), $this->inputPayload(['quantity' => 40, 'reason' => 'Stock opname']))
            ->assertSessionHasErrors('quantity');

        $this->assertSame(1, StockRequest::count());
    }

    public function test_pending_product_cannot_be_stocked(): void
    {
        $draft = Product::factory()->pending()->create();

        $this->actingAs($this->logistik)->from(route('logistik.stock-inputs.create'))
            ->post(route('logistik.stock-inputs.store'), $this->inputPayload(['product_id' => $draft->id]))
            ->assertSessionHasErrors('product_id');
    }

    public function test_owner_can_revise_and_cancel_pending_request(): void
    {
        $this->actingAs($this->logistik)->post(route('logistik.stock-edits.store'), $this->inputPayload(['quantity' => 35, 'reason' => 'Stock opname gudang']));
        $request = StockRequest::sole();

        $this->actingAs($this->logistik)->get(route('logistik.stock-edits.edit', $request))->assertOk()->assertSee('Stock opname gudang');

        $this->actingAs($this->logistik)
            ->put(route('logistik.stock-edits.update', $request), $this->inputPayload(['area_id' => $this->sooko->id, 'quantity' => 12, 'reason' => 'Hitung ulang Sooko']))
            ->assertRedirect(route('logistik.stock-edits.show', $request));

        $request->refresh();
        $this->assertSame($this->sooko->id, $request->area_id);
        $this->assertSame(12, $request->quantity);
        $this->assertSame(0, $request->stock_at_request);
        $this->assertTrue($request->isPending());

        $this->actingAs($this->logistik)->delete(route('logistik.stock-edits.destroy', $request))
            ->assertRedirect(route('logistik.stock-edits.index'));
        $this->assertSame(0, StockRequest::count());
    }

    public function test_other_logistik_and_decided_requests_cannot_be_changed(): void
    {
        $this->actingAs($this->logistik)->post(route('logistik.stock-inputs.store'), $this->inputPayload());
        $request = StockRequest::sole();
        $other = User::factory()->logistik()->create();

        // Logistik lain boleh melihat, tapi tidak bisa mengubah/membatalkan.
        $this->actingAs($other)->get(route('logistik.stock-inputs.show', $request))->assertOk()->assertDontSee('Batalkan pengajuan');
        $this->actingAs($other)->get(route('logistik.stock-inputs.edit', $request))->assertRedirect(route('logistik.stock-inputs.show', $request));
        $this->actingAs($other)->delete(route('logistik.stock-inputs.destroy', $request))->assertSessionHas('error');
        $this->assertSame(1, StockRequest::count());

        // Ditolak Master: tidak bisa diubah, tapi bisa diajukan ulang (prefill dari data lama).
        app(ApprovalInboxService::class)->decide('stock_input', $request->id, $this->master, 'rejected', 'Surat jalan tidak terbaca');
        $this->actingAs($this->logistik)->put(route('logistik.stock-inputs.update', $request), $this->inputPayload(['quantity' => 5]))
            ->assertRedirect(route('logistik.stock-inputs.show', $request));
        $this->assertSame(24, $request->fresh()->quantity);

        $this->actingAs($this->logistik)->get(route('logistik.stock-inputs.show', $request))
            ->assertSee('Ditolak')->assertSee('Surat jalan tidak terbaca')->assertSee('Ajukan ulang');
        $this->actingAs($this->logistik)->get(route('logistik.stock-inputs.create', ['from' => $request->id]))
            ->assertOk()->assertSee('Mengajukan ulang')->assertSee('Kiriman pabrik SJ-001');
    }

    public function test_request_of_other_type_returns_404(): void
    {
        $this->actingAs($this->logistik)->post(route('logistik.stock-inputs.store'), $this->inputPayload());
        $request = StockRequest::sole();

        $this->actingAs($this->logistik)->get(route('logistik.stock-edits.show', $request))->assertNotFound();
        $this->actingAs($this->logistik)->get(route('logistik.stock-inputs.index'))->assertOk()->assertSee('Teh Botol');
        $this->actingAs($this->logistik)->get(route('logistik.stock-edits.index'))->assertOk()->assertDontSee('Teh Botol');
    }
}
