<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AssetNameTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_the_name_comes_from_the_tag_number_and_type(): void
    {
        $this->assertSame('INFINECS12', Asset::nameFromTag('laptop', 'ISSBL012'));
        $this->assertSame('INFINECSD12', Asset::nameFromTag('desktop', 'ISSBD012'));
        $this->assertSame('INFINECSM7', Asset::nameFromTag('monitor', 'ISSBM007'));
        $this->assertSame('INFINECSSP3', Asset::nameFromTag('speakerphone', 'ISSBP003'));
        $this->assertSame('INFINECSM12', Asset::nameFromTag(null, 'ISSBM012'), 'Type falls back to the tag prefix');
        $this->assertSame('INFINECS12A', Asset::nameFromTag('laptop', 'ISSBL12a'), 'Non-numeric part is kept');
        $this->assertNull(Asset::nameFromTag('laptop', 'ISSBL'));
    }

    public function test_creating_and_editing_set_the_name_from_the_tag(): void
    {
        $this->post(route('assets.store'), [
            'type' => 'laptop',
            'asset_tag_suffix' => '012',
            'name' => 'Typed by hand',
            'status' => 'available',
        ])->assertSessionHasNoErrors();

        $asset = Asset::where('asset_tag', 'ISSBL012')->firstOrFail();
        $this->assertSame('INFINECS12', $asset->name);

        $this->put(route('assets.update', $asset), [
            'type' => 'laptop',
            'asset_tag_suffix' => '040',
            'status' => 'available',
        ])->assertSessionHasNoErrors();

        $this->assertSame('INFINECS40', $asset->fresh()->name);
    }

    public function test_sync_command_renames_existing_assets(): void
    {
        $asset = Asset::create(['type' => 'monitor', 'asset_tag' => 'ISSBM012', 'name' => 'x', 'status' => 'available']);
        DB::table('assets')->where('id', $asset->id)->update(['name' => 'Dell 24 Monitor']);

        $this->artisan('assets:sync-names', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('Dell 24 Monitor', $asset->fresh()->name, 'Dry run saves nothing');

        $this->artisan('assets:sync-names')->expectsOutputToContain('1 asset(s) renamed.')->assertSuccessful();
        $this->assertSame('INFINECSM12', $asset->fresh()->name);
        $this->assertDatabaseHas('asset_histories', ['asset_id' => $asset->id, 'notes' => 'Renamed to match the asset tag']);
    }
}
