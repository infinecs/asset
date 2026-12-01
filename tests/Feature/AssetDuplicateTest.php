<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Employee;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssetDuplicateTest extends TestCase
{
    use RefreshDatabase;

    private Asset $original;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'admin']));

        $employee = Employee::create(['name' => 'NUR AISYAH', 'id_number' => 'INF001', 'email' => 'aisyah@example.com', 'status' => 'active']);
        $this->original = Asset::create([
            'type' => 'laptop',
            'asset_tag' => 'ISSBL023',
            'name' => 'Dell Latitude 5450',
            'model' => 'Latitude 5450',
            'serial_number' => 'SN-ORIGINAL',
            'location_id' => Location::create(['name' => 'Infinecs P2', 'code' => 'P2'])->id,
            'cpu' => 'Intel Core Ultra 5 135U',
            'ram' => '16GB',
            'storage' => '512GB SSD',
            'purchase_date' => '2026-11-01',
            'purchase_cost' => 4200,
            'assigned_to' => $employee->id,
            'status' => 'in_use',
        ]);
    }

    public function test_the_form_suggests_tags_counting_up_from_the_original(): void
    {
        Asset::create(['type' => 'laptop', 'asset_tag' => 'ISSBL025', 'name' => 'Other', 'status' => 'available']);

        $this->get(route('assets.duplicate', $this->original))
            ->assertOk()
            ->assertViewHas('prefix', 'ISSBL')
            ->assertViewHas('startAfter', 23)
            ->assertViewHas('usedNumbers', fn ($used) => $used->all() === [25])
            ->assertViewHas('padWidth', 3);
    }

    public function test_duplicates_copy_the_specs_with_their_own_tags_and_serials(): void
    {
        $this->post(route('assets.duplicate.store', $this->original), ['items' => [
            ['asset_tag_suffix' => '024', 'serial_number' => 'SN-1', 'service_tag' => ''],
            ['asset_tag_suffix' => '026', 'serial_number' => 'SN-2', 'service_tag' => 'ST-2'],
        ]])->assertSessionHasNoErrors()
            ->assertSessionHas('success', '2 copies of ISSBL023 created: ISSBL024, ISSBL026.');

        $copy = Asset::where('asset_tag', 'ISSBL026')->firstOrFail();
        $this->assertSame('INFINECS26', $copy->name, 'Each copy is named from its own tag');
        $this->assertSame('Latitude 5450', $copy->model);
        $this->assertSame('Intel Core Ultra 5 135U', $copy->cpu);
        $this->assertSame('16GB', $copy->ram);
        $this->assertSame($this->original->location_id, $copy->location_id);
        $this->assertSame('2026-11-01', $copy->purchase_date->format('Y-m-d'));
        $this->assertSame('SN-2', $copy->serial_number);
        $this->assertSame('ST-2', $copy->service_tag);
        $this->assertSame('available', $copy->status);
        $this->assertNull($copy->assigned_to);
        $this->assertNull($copy->assigned_at);
        $this->assertDatabaseHas('asset_histories', ['asset_id' => $copy->id, 'notes' => 'Asset created as a duplicate of ISSBL023']);
    }

    public function test_tags_must_be_new_and_serials_not_repeated(): void
    {
        $this->post(route('assets.duplicate.store', $this->original), ['items' => [
            ['asset_tag_suffix' => '023', 'serial_number' => 'SN-1'],
            ['asset_tag_suffix' => '024', 'serial_number' => 'SN-1'],
            ['asset_tag_suffix' => '024', 'serial_number' => 'SN-3'],
        ]])->assertSessionHasErrors(['items.0.asset_tag', 'items.1.asset_tag', 'items.2.asset_tag']);

        $this->post(route('assets.duplicate.store', $this->original), ['items' => [
            ['asset_tag_suffix' => '024', 'serial_number' => 'SN-1'],
            ['asset_tag_suffix' => '025', 'serial_number' => 'SN-1'],
        ]])->assertSessionHasErrors(['items.0.serial_number', 'items.1.serial_number']);

        $this->assertSame(1, Asset::count());
    }

    public function test_only_admins_can_duplicate(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'user']));

        $this->get(route('assets.duplicate', $this->original))->assertForbidden();
        $this->post(route('assets.duplicate.store', $this->original), ['items' => [['asset_tag_suffix' => '024']]])->assertForbidden();
    }
}
