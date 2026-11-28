<?php

namespace Tests\Feature\Logistik;

use App\Models\Product;
use App\Models\ProductChangeRequest;
use App\Models\User;
use App\Services\ApprovalInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Logistik: ajukan perubahan data SKU yang sudah disetujui -> Approval Master -> diterapkan. */
class ProductChangeRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $logistik;

    private User $master;

    private Product $teh;

    protected function setUp(): void
    {
        parent::setUp();

        $this->master = User::factory()->master()->create();
        $this->logistik = User::factory()->logistik()->create();
        $this->teh = Product::factory()->create(['name' => 'Teh Botol', 'selling_price' => 48000, 'unit' => 'dus', 'unit_content' => 24, 'min_stock' => 10, 'category' => 'Minuman']);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Teh Botol', 'category' => 'Minuman', 'unit' => 'dus', 'unit_content' => 24,
            'barcode' => $this->teh->barcode, 'selling_price' => '50.000', 'min_stock' => 10,
            'description' => $this->teh->description, 'reason' => 'Harga naik dari distributor',
        ], $override);
    }

    public function test_change_request_is_approved_by_master_and_applied(): void
    {
        $this->actingAs($this->logistik)->get(route('logistik.products.show', $this->teh))->assertSee('Ajukan perubahan data');
        $this->actingAs($this->logistik)->get(route('logistik.products.change-request.edit', $this->teh))
            ->assertOk()->assertSee('Ajukan Perubahan SKU')->assertSee('Alasan perubahan');

        $this->actingAs($this->logistik)->post(route('logistik.products.change-request.store', $this->teh), $this->payload())
            ->assertRedirect(route('logistik.products.show', $this->teh));

        $request = ProductChangeRequest::sole();
        $this->assertSame(['selling_price' => ['old' => '48000', 'new' => '50000']], $request->changes);
        $this->assertSame(48000, $this->teh->fresh()->selling_price); // belum berubah

        // Halaman Logistik: status menunggu, tombol ajukan disembunyikan, tampil di Riwayat Approval.
        $this->actingAs($this->logistik)->get(route('logistik.products.show', $this->teh))
            ->assertSee('Perubahan data SKU sedang menunggu approval Master.')->assertDontSee('Ajukan perubahan data')
            ->assertSee('Rp 48.000')->assertSee('Rp 50.000');
        $this->actingAs($this->logistik)->get(route('logistik.approval-history.index'))->assertSee('Perubahan SKU');

        // Master: muncul di kotak masuk Approval & detailnya.
        $this->actingAs($this->master)->get(route('master.approvals.index'))->assertSee('Perubahan SKU')->assertSee('Teh Botol');
        $this->actingAs($this->master)->get(route('master.approvals.show', ['product_change', $request->id]))
            ->assertOk()->assertSee('Harga jual')->assertSee('Harga naik dari distributor');

        $this->actingAs($this->master)->post(route('master.approvals.approve', ['product_change', $request->id]))->assertRedirect();

        $this->assertSame(50000, $this->teh->fresh()->selling_price);
        $this->assertNotNull($request->fresh()->applied_at);
    }

    public function test_rules_no_change_duplicate_reject_and_cancel(): void
    {
        // Tanpa perubahan.
        $this->actingAs($this->logistik)->from(route('logistik.products.change-request.edit', $this->teh))
            ->post(route('logistik.products.change-request.store', $this->teh), $this->payload(['selling_price' => '48000']))
            ->assertSessionHasErrors('changes');
        // Alasan wajib.
        $this->actingAs($this->logistik)->post(route('logistik.products.change-request.store', $this->teh), $this->payload(['reason' => '']))
            ->assertSessionHasErrors('reason');

        $this->actingAs($this->logistik)->post(route('logistik.products.change-request.store', $this->teh), $this->payload(['name' => 'Teh Botol Sosro']));
        $request = ProductChangeRequest::sole();

        // Satu pengajuan menunggu per SKU.
        $this->actingAs($this->logistik)->get(route('logistik.products.change-request.edit', $this->teh))->assertRedirect(route('logistik.products.show', $this->teh));

        // Ditolak Master: produk tetap, catatan tampil, bisa ajukan lagi.
        app(ApprovalInboxService::class)->decide('product_change', $request->id, $this->master, 'rejected', 'Nama harus sesuai kemasan');
        $this->assertSame('Teh Botol', $this->teh->fresh()->name);
        $this->actingAs($this->logistik)->get(route('logistik.products.show', $this->teh))->assertSee('Nama harus sesuai kemasan')->assertSee('Ajukan perubahan data');

        // Batal oleh pengaju; logistik lain tidak bisa.
        $this->actingAs($this->logistik)->post(route('logistik.products.change-request.store', $this->teh), $this->payload(['min_stock' => 20]));
        $second = ProductChangeRequest::latest('id')->first();
        $this->actingAs(User::factory()->logistik()->create())->delete(route('logistik.products.change-request.destroy', $second))->assertSessionHas('error');
        $this->actingAs($this->logistik)->delete(route('logistik.products.change-request.destroy', $second))->assertSessionHas('success');
        $this->assertNull(ProductChangeRequest::find($second->id));

        // SKU yang belum disetujui tidak lewat jalur ini.
        $pending = Product::factory()->pending()->create(['created_by' => $this->logistik->id]);
        $this->actingAs($this->logistik)->get(route('logistik.products.change-request.edit', $pending))->assertRedirect(route('logistik.products.show', $pending));
    }
}
