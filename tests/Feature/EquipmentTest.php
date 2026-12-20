<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Equipment;
use App\Models\EquipmentMovement;
use App\Models\Store;
use App\Models\User;
use App\Notifications\WorkflowAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Concerns\BuildsFixtures;
use Tests\TestCase;

class EquipmentTest extends TestCase
{
    use BuildsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildFixtures();
    }

    private function register(array $extra = []): Equipment
    {
        $this->actingAs($this->store)->post(route('equipment.store'), [
            'asset_no' => 'EQ-001', 'name' => 'Concrete mixer', 'category' => 'Plant', 'condition' => 'good', 'home_store_id' => Store::DEFAULT_ID, ...$extra,
        ])->assertSessionHasNoErrors();

        return Equipment::where('asset_no', $extra['asset_no'] ?? 'EQ-001')->sole();
    }

    private function act(Equipment $e, string $action, array $data, ?User $as = null)
    {
        return $this->actingAs($as ?? $this->store)->post(route('equipment.act', [$e, $action]), $data);
    }

    public function test_full_life_cycle_with_history(): void
    {
        Notification::fake();
        $e = $this->register();
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_id' => $this->staff->id, 'due_on' => now()->addDays(7)->toDateString()])
            ->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertSame('checked_out', $e->status);
        $this->assertSame($this->staff->id, $e->holder_id);
        Notification::assertSentTo($this->staff, WorkflowAlert::class);

        // Cannot be checked out twice.
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_name' => 'X'])->assertSessionHasErrors();

        // Returned damaged: straight to maintenance, holder cleared.
        $this->act($e, 'check-in', ['condition' => 'damaged'])->assertSessionHasErrors(); // needs a note
        $this->act($e, 'check-in', ['condition' => 'damaged', 'notes' => 'Drum dented'])->assertSessionHasNoErrors();
        $e->refresh();
        $this->assertSame('maintenance', $e->status);
        $this->assertNull($e->holder_id);
        $this->assertNull($e->project_id);

        $this->act($e, 'repaired', ['condition' => 'good'])->assertSessionHasNoErrors();
        $this->act($e, 'retire', ['notes' => 'Old'])->assertSessionHasNoErrors();
        $this->assertSame('retired', $e->fresh()->status);
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_name' => 'X'])->assertSessionHasErrors();

        $this->assertSame(['check_out', 'check_in', 'repaired', 'retired'], EquipmentMovement::orderBy('id')->pluck('type')->all());
        $this->actingAs($this->admin)->get(route('equipment.show', $e))->assertOk()->assertSee('Drum dented')->assertSee('Back from repair');
    }

    public function test_movements_are_append_only(): void
    {
        $e = $this->register();
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_name' => 'Foreman Joe']);
        $this->expectException(\LogicException::class);
        EquipmentMovement::first()->update(['notes' => 'edited']);
    }

    public function test_checkout_needs_a_holder_and_an_open_project_and_future_date(): void
    {
        $e = $this->register();
        $this->act($e, 'check-out', ['project_id' => $this->project->id])->assertSessionHasErrors();
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_name' => 'Joe', 'due_on' => now()->subDay()->toDateString()])->assertSessionHasErrors();
        $this->project->update(['status' => 'completed']);
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_name' => 'Joe'])->assertSessionHasErrors();
        $this->assertSame('available', $e->fresh()->status);
    }

    public function test_only_storekeepers_of_the_home_store_or_admin_operate(): void
    {
        $e = $this->register();
        $site = Store::create(['code' => 'SITE', 'name' => 'Site', 'type' => 'site', 'project_id' => $this->project->id, 'is_active' => true]);
        $other = User::factory()->role(Role::Storekeeper)->create();
        $other->stores()->attach($site->id);

        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_name' => 'Joe'], $other)->assertForbidden();
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_name' => 'Joe'], $this->pm)->assertForbidden();
        $this->actingAs($this->staff)->post(route('equipment.store'), ['asset_no' => 'X', 'name' => 'X', 'condition' => 'good', 'home_store_id' => Store::DEFAULT_ID])->assertForbidden();
        // A storekeeper cannot register equipment into a store they do not run.
        $this->actingAs($other)->post(route('equipment.store'), ['asset_no' => 'EQ-9', 'name' => 'X', 'condition' => 'good', 'home_store_id' => Store::DEFAULT_ID])->assertForbidden();
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_name' => 'Joe'], $this->admin)->assertSessionHasNoErrors();
    }

    public function test_visibility_pm_sees_own_project_holder_sees_own(): void
    {
        $e = $this->register();
        $this->register(['asset_no' => 'EQ-002', 'name' => 'Drill']);
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_id' => $this->staff->id]);

        $this->actingAs($this->pm)->get(route('equipment.index'))->assertOk()->assertSee('EQ-001')->assertDontSee('EQ-002');
        $this->actingAs($this->otherPm)->get(route('equipment.show', $e))->assertForbidden();
        $this->actingAs($this->staff)->get(route('equipment.show', $e))->assertOk();
        $this->actingAs($this->outsider)->get(route('equipment.index'))->assertOk()->assertDontSee('EQ-001');
        $this->actingAs($this->accountant)->get(route('equipment.index'))->assertSee('EQ-002');
    }

    public function test_lost_notifies_management_and_found_restores(): void
    {
        Notification::fake();
        $e = $this->register();
        $this->act($e, 'lost', ['notes' => 'x'])->assertSessionHasErrors();
        $this->act($e, 'lost', ['notes' => 'Stolen from site'])->assertSessionHasNoErrors();
        Notification::assertSentTo($this->admin, WorkflowAlert::class);
        $this->act($e, 'found', ['condition' => 'fair'])->assertSessionHasNoErrors();
        $this->assertSame('available', $e->fresh()->status);
        $this->assertSame('fair', $e->fresh()->condition);
    }

    public function test_overdue_reminders_and_filter(): void
    {
        Notification::fake();
        $e = $this->register();
        $this->act($e, 'check-out', ['project_id' => $this->project->id, 'holder_id' => $this->staff->id, 'due_on' => now()->addDay()->toDateString()]);
        $this->travel(3)->days();
        $this->assertTrue($e->fresh()->isOverdue());
        $this->artisan('cms:equipment-overdue')->expectsOutputToContain('1 overdue')->assertExitCode(0);
        Notification::assertSentTo($this->staff, WorkflowAlert::class, fn ($n) => str_contains($n->subject, 'Please return EQ-001'));
        Notification::assertSentTo($this->store, WorkflowAlert::class, fn ($n) => str_contains($n->subject, 'Equipment overdue'));
        $this->actingAs($this->admin)->get(route('equipment.index', ['status' => 'overdue']))->assertSee('EQ-001');
    }

    public function test_scan_and_labels(): void
    {
        $e = $this->register(['barcode' => 'TOOL123']);
        $this->actingAs($this->store)->get(route('equipment.scan', ['code' => 'eq-001']))->assertRedirect(route('equipment.show', $e));
        $this->actingAs($this->store)->get(route('equipment.scan', ['code' => 'TOOL123']))->assertRedirect(route('equipment.show', $e));
        $this->actingAs($this->store)->get(route('equipment.labels'))->assertOk()->assertSee('aria-label="Barcode TOOL123"', false);
        $this->actingAs($this->staff)->get(route('equipment.labels'))->assertForbidden();
    }

    public function test_mobile_api(): void
    {
        $e = $this->register();
        $token = $this->store->createToken('t')->plainTextToken;
        $this->withToken($token)->postJson("/api/v1/equipment/{$e->id}/check-out", ['project_id' => $this->project->id, 'holder_name' => 'Joe'])
            ->assertOk()->assertJsonPath('data.status', 'checked_out')->assertJsonPath('data.holder', 'Joe');
        $this->withToken($token)->getJson('/api/v1/equipment?code=EQ-001')->assertOk()->assertJsonPath('data.0.can_operate', true);
        $this->withToken($token)->getJson("/api/v1/equipment/{$e->id}")->assertOk()->assertJsonPath('data.history.0.type', 'check_out');
        $this->withToken($token)->postJson("/api/v1/equipment/{$e->id}/check-out", ['project_id' => $this->project->id, 'holder_name' => 'Joe'])->assertStatus(409);
    }
}
