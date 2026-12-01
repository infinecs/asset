<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            // When the current assignee (employee or non-employee) got the asset; null when unassigned.
            $table->timestamp('assigned_at')->nullable()->after('assigned_to_other');
        });

        // Backfill from the history log: the latest change that set the assignee, otherwise the
        // asset's creation (it was assigned when created).
        DB::table('assets')
            ->where(fn ($q) => $q->whereNotNull('assigned_to')->orWhereNotNull('assigned_to_other'))
            ->select('id', 'created_at')
            ->orderBy('id')
            ->each(function ($asset) {
                $assignedAt = DB::table('asset_histories')
                    ->where('asset_id', $asset->id)
                    ->where(fn ($q) => $q->where('changes', 'like', '%"assigned_to"%')
                        ->orWhere('changes', 'like', '%"assigned_to_other"%'))
                    ->orderByDesc('created_at')
                    ->orderByDesc('id')
                    ->get(['changes', 'created_at'])
                    ->first(function ($history) {
                        $changes = json_decode($history->changes ?? '', true) ?: [];

                        return !empty($changes['assigned_to']['new']) || !empty($changes['assigned_to_other']['new']);
                    })?->created_at;

                DB::table('assets')->where('id', $asset->id)->update(['assigned_at' => $assignedAt ?? $asset->created_at]);
            });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            $table->dropColumn('assigned_at');
        });
    }
};
