<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\AssetHistory;
use Illuminate\Console\Command;

class SyncAssetNames extends Command
{
    protected $signature = 'assets:sync-names {--dry-run : List the renames without saving them}';

    protected $description = 'Rename every asset to match its asset tag (ISSBL012 -> INFINECS12, ISSBM012 -> INFINECSM12)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rows = [];

        Asset::orderBy('asset_tag')->each(function (Asset $asset) use ($dryRun, &$rows) {
            $name = Asset::nameFromTag($asset->type, $asset->asset_tag);
            if ($name === null || $name === $asset->name) {
                return;
            }

            $rows[] = [$asset->asset_tag, $asset->name, $name];

            if ($dryRun) {
                return;
            }

            $oldName = $asset->name;
            // The saving hook sets the name from the tag; saveQuietly isn't used so the hook runs.
            $asset->save();

            AssetHistory::create([
                'asset_id' => $asset->id,
                'user_id' => null,
                'action' => 'updated',
                'notes' => 'Renamed to match the asset tag',
                'changes' => ['name' => ['old' => $oldName, 'new' => $name]],
            ]);
        });

        if ($rows) {
            $this->table(['Tag', 'Current Name', 'New Name'], $rows);
        }

        $count = count($rows);
        $this->info($dryRun
            ? "{$count} asset(s) would be renamed. Run again without --dry-run to apply."
            : "{$count} asset(s) renamed.");

        return self::SUCCESS;
    }
}
