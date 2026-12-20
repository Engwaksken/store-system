<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\DocumentPhoto;
use App\Models\MaterialIssue;
use App\Models\StockReceipt;
use App\Models\Store;
use App\Services\PhotoProof;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class PhotoProofTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->buildFixtures();
    }

    private function receiptPayload(array $extra = []): array
    {
        return [
            'type' => 'purchase', 'store_id' => Store::DEFAULT_ID, 'received_on' => now()->toDateString(), 'supplier_name' => 'Hima',
            'lines' => [['item_id' => $this->cement->id, 'qty' => 10, 'unit_cost' => 30000]], ...$extra,
        ];
    }

    private function receipt(): StockReceipt
    {
        return app(StockService::class)->receive($this->store, ['type' => 'purchase', 'store_id' => Store::DEFAULT_ID, 'received_on' => now()->toDateString(), 'supplier_name' => 'Hima'],
            [['item_id' => $this->cement->id, 'qty' => 50, 'unit_cost' => 30000]]);
    }

    public function test_delivery_note_photo_sent_with_the_receipt_is_kept_privately(): void
    {
        $this->actingAs($this->store)->post(route('receipts.store'), $this->receiptPayload([
            'photos' => [UploadedFile::fake()->image('dn.jpg', 800, 600)],
        ]))->assertSessionHasNoErrors();

        $receipt = StockReceipt::latest('id')->first();
        $photo = $receipt->photos->sole();
        $this->assertSame('delivery_note', $photo->kind);
        Storage::disk('local')->assertExists($photo->path);
        $this->assertStringStartsWith('photo-proof/receipts/'.$receipt->id.'/', $photo->path);

        $this->actingAs($this->accountant)->get(route('photos.show', $photo))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->staff)->get(route('photos.show', $photo))->assertForbidden();
        $this->actingAs($this->admin)->get(route('receipts.show', $receipt))->assertOk()->assertSee(route('photos.show', $photo), false);
    }

    public function test_setting_makes_the_delivery_note_photo_required(): void
    {
        $this->actingAs($this->admin)->get(route('settings.edit'))->assertSee('require_delivery_photo', false);
        AppSetting::put(PhotoProof::SETTING_REQUIRE_DELIVERY, '1');

        $this->actingAs($this->store)->post(route('receipts.store'), $this->receiptPayload())->assertSessionHasErrors('photos');
        $this->assertSame(0, StockReceipt::count());

        // Opening balances are not deliveries: no photo needed.
        $this->actingAs($this->store)->post(route('receipts.store'), $this->receiptPayload(['type' => 'opening', 'supplier_name' => null]))->assertSessionHasNoErrors();

        // Mobile API enforces it too.
        $token = $this->store->createToken('t')->plainTextToken;
        $body = ['store_id' => Store::DEFAULT_ID, 'received_on' => now()->toDateString(), 'supplier_name' => 'Hima', 'lines' => [['item_id' => $this->cement->id, 'qty' => 5, 'unit_cost' => 100]]];
        $this->withToken($token)->postJson('/api/v1/receipts', $body)->assertStatus(422)->assertJsonValidationErrors('photos');
        $this->withToken($token)->post('/api/v1/receipts', $body + ['photos' => [UploadedFile::fake()->image('dn.png')]], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.photos.0.kind', 'delivery_note');
    }

    public function test_photos_added_later_and_only_by_those_allowed(): void
    {
        $receipt = $this->receipt();
        $this->actingAs($this->pm)->post(route('receipts.photos.store', $receipt), ['kind' => 'goods', 'photos' => [UploadedFile::fake()->image('a.jpg')]])->assertForbidden();
        $this->actingAs($this->store)->post(route('receipts.photos.store', $receipt), ['kind' => 'handover', 'photos' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasErrors('kind');
        $this->actingAs($this->store)->post(route('receipts.photos.store', $receipt), ['kind' => 'goods', 'photos' => [UploadedFile::fake()->create('a.exe', 10)]])->assertSessionHasErrors('photos.0');
        $this->actingAs($this->store)->post(route('receipts.photos.store', $receipt), ['kind' => 'goods', 'caption' => 'Bags torn', 'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->create('scan.pdf', 50, 'application/pdf')]])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, $receipt->photos()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'photo.added']);
    }

    public function test_photos_are_append_only(): void
    {
        $receipt = $this->receipt();
        app(PhotoProof::class)->attach($this->store, $receipt, [UploadedFile::fake()->image('a.jpg')], 'goods');
        $this->expectException(\LogicException::class);
        DocumentPhoto::first()->delete();
    }

    public function test_handover_photo_on_issue_and_requester_can_add_one(): void
    {
        $this->receipt();
        $request = $this->approvedRequest();
        $this->actingAs($this->store)->post(route('issues.store', $request), [
            'qty' => [$request->lines->first()->id => 5], 'recipient_name' => 'Brian',
            'photos' => [UploadedFile::fake()->image('handover.jpg')],
        ])->assertSessionHasNoErrors();
        $issue = MaterialIssue::latest('id')->first();
        $this->assertSame('handover', $issue->photos->sole()->kind);

        // The requester (receiving on site) can add their own photo; via the mobile API.
        $token = $request->requester->createToken('t')->plainTextToken;
        $this->withToken($token)->post("/api/v1/issues/{$issue->id}/photos", ['kind' => 'damage', 'photo' => UploadedFile::fake()->image('d.jpg')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonCount(2, 'data.photos');
        $this->withToken($token)->getJson("/api/v1/issues/{$issue->id}")->assertJsonPath('data.can_add_photo', true)->assertJsonPath('data.photos.1.kind', 'damage');
        $this->withToken($token)->get('/api/v1/photos/'.$issue->photos()->first()->id)->assertOk();
    }
}
