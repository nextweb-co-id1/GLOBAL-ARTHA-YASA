<?php

namespace Tests\Feature\Logistik;

use App\Enums\ProductApprovalStatus;
use App\Models\Area;
use App\Models\Product;
use App\Models\User;
use App\Services\ApprovalInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Panel Logistik: Input SKU (pengajuan produk baru) & Riwayat Approval. */
class ProductSkuPageTest extends TestCase
{
    use RefreshDatabase;

    private User $logistik;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->master = User::factory()->master()->create();
        $this->logistik = User::factory()->logistik()->create();
        Area::factory()->create();
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'name' => 'Kopi Susu Botol',
            'category' => 'Minuman',
            'unit' => 'dus',
            'unit_content' => 12,
            'selling_price' => '60.000',
            'min_stock' => 5,
            'description' => 'Kopi susu siap minum.',
        ], $override);
    }

    public function test_logistik_submits_new_sku_as_pending_with_auto_code(): void
    {
        $this->actingAs($this->logistik)->get(route('logistik.products.create'))->assertOk()->assertSee('Ajukan SKU Baru');

        $this->actingAs($this->logistik)->post(route('logistik.products.store'), $this->payload())->assertRedirect();

        $product = Product::sole();
        $this->assertSame(ProductApprovalStatus::Pending, $product->approval_status);
        $this->assertSame($this->logistik->id, $product->created_by);
        $this->assertSame(60000, $product->selling_price);
        $this->assertStringStartsWith('PRD-', $product->sku);

        // Muncul di kotak masuk Approval master.
        $this->actingAs($this->master)->get(route('master.approvals.index'))->assertOk()->assertSee('Kopi Susu Botol');
    }

    public function test_validation_and_unique_sku(): void
    {
        Product::factory()->create(['sku' => 'KOPI-01']);

        $this->actingAs($this->logistik)->from(route('logistik.products.create'))
            ->post(route('logistik.products.store'), $this->payload(['sku' => 'kopi-01', 'name' => '', 'selling_price' => '0', 'unit' => 'liter']))
            ->assertSessionHasErrors(['sku', 'name', 'selling_price', 'unit']);

        $this->assertSame(1, Product::count());
    }

    public function test_rejected_sku_can_be_revised_and_resubmitted(): void
    {
        $this->actingAs($this->logistik)->post(route('logistik.products.store'), $this->payload());
        $product = Product::sole();
        app(ApprovalInboxService::class)->decide('product_sku', $product->id, $this->master, 'rejected', 'Harga belum sesuai pricelist');

        $this->actingAs($this->logistik)->get(route('logistik.products.edit', $product))
            ->assertOk()->assertSee('Revisi SKU')->assertSee('Harga belum sesuai pricelist');

        $this->actingAs($this->logistik)
            ->put(route('logistik.products.update', $product), $this->payload(['selling_price' => '58000', 'sku' => '']))
            ->assertRedirect(route('logistik.products.show', $product))
            ->assertSessionHas('success', 'SKU diajukan ulang. Menunggu persetujuan Master.');

        $product->refresh();
        $this->assertSame(ProductApprovalStatus::Pending, $product->approval_status);
        $this->assertNull($product->rejection_note);
        $this->assertSame(58000, $product->selling_price);
        $this->assertStringStartsWith('PRD-', $product->sku);
    }

    public function test_approved_or_other_users_sku_is_read_only(): void
    {
        $approved = Product::factory()->create(['created_by' => $this->logistik->id]);
        $others = Product::factory()->pending()->create(['created_by' => User::factory()->logistik()->create()->id]);

        foreach ([$approved, $others] as $product) {
            $this->actingAs($this->logistik)->get(route('logistik.products.edit', $product))
                ->assertRedirect(route('logistik.products.show', $product));
            $this->actingAs($this->logistik)->put(route('logistik.products.update', $product), $this->payload())
                ->assertRedirect(route('logistik.products.show', $product))->assertSessionHas('error');
            $this->actingAs($this->logistik)->delete(route('logistik.products.destroy', $product))->assertSessionHas('error');
        }

        $this->assertSame(ProductApprovalStatus::Approved, $approved->fresh()->approval_status);
        $this->assertNotSame('Kopi Susu Botol', $others->fresh()->name);
        $this->assertSame(2, Product::count());
    }

    public function test_own_pending_sku_can_be_deleted(): void
    {
        $this->actingAs($this->logistik)->post(route('logistik.products.store'), $this->payload());
        $product = Product::sole();

        $this->actingAs($this->logistik)->delete(route('logistik.products.destroy', $product))
            ->assertRedirect(route('logistik.products.index'));

        $this->assertSoftDeleted($product);
        $this->actingAs($this->logistik)->get(route('logistik.products.show', $product))->assertNotFound();
    }

    public function test_approval_history_lists_stock_and_sku_submissions(): void
    {
        $this->actingAs($this->logistik)->post(route('logistik.products.store'), $this->payload());
        $sku = Product::sole();
        app(ApprovalInboxService::class)->decide('product_sku', $sku->id, $this->master, 'approved');

        $this->actingAs($this->logistik)->post(route('logistik.stock-inputs.store'), [
            'product_id' => $sku->id, 'area_id' => Area::first()->id, 'quantity' => 10, 'reason' => 'Stok perdana',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->logistik)->get(route('logistik.approval-history.index'))
            ->assertOk()
            ->assertSeeInOrder(['Input stok', 'Kopi Susu Botol', 'Menunggu', 'SKU baru', 'Kopi Susu Botol', 'Disetujui']);

        $this->actingAs($this->logistik)->get(route('logistik.approval-history.index', ['status' => 'approved']))
            ->assertOk()->assertSee('SKU baru')->assertDontSee('+10');

        // Pengajuan Logistik lain tidak tampil.
        $this->actingAs(User::factory()->logistik()->create())->get(route('logistik.approval-history.index'))
            ->assertOk()->assertSee('Belum ada pengajuan.');
    }
}
