<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Models\AssetHistory;
use App\Models\Location;
use Illuminate\Console\Command;

class SyncAssetLocations extends Command
{
    protected $signature = 'assets:sync-locations {--dry-run : List the moves without saving them}';

    protected $description = 'Move every asset assigned to an employee to that employee\'s work location (assets at a workstation keep the desk\'s office)';

    public function handle(): int
    {
        $locations = Location::all()->keyBy(fn (Location $l) => mb_strtolower(trim($l->name)));
        $dryRun = (bool) $this->option('dry-run');

        $rows = [];
        $skipped = [];

        Asset::with(['assignedEmployee', 'location'])
            ->whereNotNull('assigned_to')
            ->whereNull('workstation_id')
            ->orderBy('asset_tag')
            ->each(function (Asset $asset) use ($locations, $dryRun, &$rows, &$skipped) {
                $employee = $asset->assignedEmployee;
                $workLocation = trim((string) $employee?->work_location);
                if ($workLocation === '') {
                    return;
                }

                $target = $locations->get(mb_strtolower($workLocation));
                if (!$target) {
                    $skipped[] = [$asset->asset_tag, $employee->name, $workLocation];
                    return;
                }

                if ((int) $asset->location_id === (int) $target->id) {
                    return;
                }

                $rows[] = [$asset->asset_tag, $asset->name, $employee->name, $asset->location?->name ?? '-', $target->name];

                if ($dryRun) {
                    return;
                }

                $oldLocationId = $asset->location_id;
                $asset->update(['location_id' => $target->id]);

                AssetHistory::create([
                    'asset_id' => $asset->id,
                    'user_id' => null,
                    'action' => 'updated',
                    'notes' => 'Location set to ' . $employee->name . '\'s work location',
                    'changes' => ['location_id' => ['old' => $oldLocationId, 'new' => $target->id]],
                ]);
            });

        if ($rows) {
            $this->table(['Tag', 'Asset', 'Assigned To', 'From', 'To'], $rows);
        }

        if ($skipped) {
            $this->warn('Skipped: the work location does not match any location name.');
            $this->table(['Tag', 'Assigned To', 'Work Location'], $skipped);
        }

        $count = count($rows);
        $this->info($dryRun
            ? "{$count} asset(s) would move. Run again without --dry-run to apply."
            : "{$count} asset(s) moved.");

        return self::SUCCESS;
    }
}
