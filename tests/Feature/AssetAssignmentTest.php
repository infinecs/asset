<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use App\Models\Workstation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AssetAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private Location $hq;
    private Location $branch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->hq = Location::create(['name' => 'Infinecs HQ', 'code' => 'HQ']);
        $this->branch = Location::create(['name' => 'Infinecs Branch', 'code' => 'BR']);
    }

    private function employee(string $idNumber, ?string $workLocation): Employee
    {
        return Employee::create([
            'name' => 'EMPLOYEE ' . $idNumber,
            'id_number' => $idNumber,
            'email' => strtolower($idNumber) . '@example.com',
            'status' => 'active',
            'work_location' => $workLocation,
        ]);
    }

    private function asset(string $tag, array $attributes = []): Asset
    {
        return Asset::create(array_merge([
            'type' => 'laptop',
            'asset_tag' => 'ISSBL' . $tag,
            'name' => 'Laptop ' . $tag,
            'status' => 'available',
        ], $attributes));
    }

    private function form(Asset $asset, array $overrides = []): array
    {
        return array_merge([
            'type' => $asset->type,
            'asset_tag_suffix' => substr($asset->asset_tag, 5),
            'name' => $asset->name,
            'status' => $asset->status,
            'location_id' => $asset->location_id,
            'workstation_id' => $asset->workstation_id,
            'assigned_to' => $asset->assigned_to,
        ], $overrides);
    }

    public function test_assigning_an_asset_moves_it_to_the_employees_work_location(): void
    {
        $employee = $this->employee('INF001', $this->branch->name);
        $asset = $this->asset('001', ['location_id' => $this->hq->id]);

        $this->put(route('assets.update', $asset), $this->form($asset, ['assigned_to' => $employee->id]))
            ->assertSessionHasNoErrors();

        $asset->refresh();
        $this->assertSame($this->branch->id, $asset->location_id);
        $this->assertNotNull($asset->assigned_at);
    }

    public function test_creating_an_assigned_asset_uses_the_employees_work_location(): void
    {
        $employee = $this->employee('INF001', $this->branch->name);

        $this->post(route('assets.store'), [
            'type' => 'laptop',
            'asset_tag_suffix' => '009',
            'name' => 'New Laptop',
            'status' => 'available',
            'location_id' => $this->hq->id,
            'assigned_to' => $employee->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('assets', ['asset_tag' => 'ISSBL009', 'location_id' => $this->branch->id, 'status' => 'in_use']);
    }

    public function test_a_hand_set_location_is_kept_while_the_assignee_stays_the_same(): void
    {
        $employee = $this->employee('INF001', $this->branch->name);
        $asset = $this->asset('001', ['assigned_to' => $employee->id, 'location_id' => $this->branch->id, 'status' => 'in_use']);

        $this->put(route('assets.update', $asset), $this->form($asset, ['location_id' => $this->hq->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->hq->id, $asset->fresh()->location_id);
    }

    public function test_a_workstation_location_wins_over_the_employees(): void
    {
        $employee = $this->employee('INF001', $this->branch->name);
        $desk = Workstation::create(['location_id' => $this->hq->id, 'room' => 'RA', 'number' => 1]);
        $monitor = $this->asset('001', ['type' => 'monitor', 'asset_tag' => 'ISSBM001']);

        $this->put(route('assets.update', $monitor), $this->form($monitor, ['workstation_id' => $desk->id, 'assigned_to' => $employee->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->hq->id, $monitor->fresh()->location_id);
    }

    public function test_an_unknown_work_location_leaves_the_location_alone(): void
    {
        $employee = $this->employee('INF001', 'Somewhere Else');
        $asset = $this->asset('001', ['location_id' => $this->hq->id]);

        $this->put(route('assets.update', $asset), $this->form($asset, ['assigned_to' => $employee->id]))
            ->assertSessionHasNoErrors();

        $this->assertSame($this->hq->id, $asset->fresh()->location_id);
    }

    public function test_unassigning_clears_the_assigned_date(): void
    {
        $employee = $this->employee('INF001', null);
        $asset = $this->asset('001', ['assigned_to' => $employee->id, 'status' => 'in_use']);
        $this->assertNotNull($asset->assigned_at);

        $this->put(route('assets.update', $asset), $this->form($asset, ['assigned_to' => null]))
            ->assertSessionHasNoErrors();

        $this->assertNull($asset->fresh()->assigned_at);
    }

    public function test_sync_command_moves_assigned_assets_to_their_employees_work_location(): void
    {
        $employee = $this->employee('INF001', 'infinecs branch');
        $laptop = $this->asset('001', ['assigned_to' => $employee->id, 'location_id' => $this->hq->id]);
        $desk = Workstation::create(['location_id' => $this->hq->id, 'room' => 'RA', 'number' => 1]);
        $monitor = $this->asset('002', ['type' => 'monitor', 'asset_tag' => 'ISSBM002', 'assigned_to' => $employee->id, 'workstation_id' => $desk->id, 'location_id' => $this->hq->id]);

        $this->artisan('assets:sync-locations', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame($this->hq->id, $laptop->fresh()->location_id, 'Dry run saves nothing');

        $this->artisan('assets:sync-locations')->expectsOutputToContain('1 asset(s) moved.')->assertSuccessful();
        $this->assertSame($this->branch->id, $laptop->fresh()->location_id);
        $this->assertSame($this->hq->id, $monitor->fresh()->location_id, 'Desk assets keep the desk office');
        $this->assertDatabaseHas('asset_histories', ['asset_id' => $laptop->id, 'notes' => 'Location set to EMPLOYEE INF001\'s work location']);
    }

    public function test_assets_can_be_listed_by_recently_or_earliest_assigned(): void
    {
        $employee = $this->employee('INF001', null);

        Carbon::setTestNow('2026-01-10 09:00');
        $this->asset('001', ['assigned_to' => $employee->id]);          // INFINECS1
        Carbon::setTestNow('2026-06-10 09:00');
        $this->asset('002', ['assigned_to_other' => 'Security PC']);    // INFINECS2
        Carbon::setTestNow();
        $this->asset('003');                                            // INFINECS3, unassigned

        $this->get(route('assets.index', ['assigned' => 'recent']))
            ->assertOk()
            ->assertSeeInOrder(['INFINECS2', 'INFINECS1'])
            ->assertDontSee('INFINECS3');

        $this->get(route('assets.index', ['assigned' => 'earliest']))
            ->assertOk()
            ->assertSeeInOrder(['INFINECS1', 'INFINECS2'])
            ->assertDontSee('INFINECS3');
    }
}
