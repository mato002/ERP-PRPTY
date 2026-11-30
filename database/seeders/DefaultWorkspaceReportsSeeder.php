<?php

namespace Database\Seeders;

use App\Services\Property\DefaultWorkspaceReportsSeeder as WorkspaceReportSeeder;
use App\Services\Property\WorkspaceReportCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DefaultWorkspaceReportsSeeder extends Seeder
{
    public function run(): void
    {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('users', 'property_portal_role')) return;
        $catalog = app(WorkspaceReportCatalog::class);
        DB::table('users')->where('property_portal_role', 'agent')->orderBy('id')->pluck('id')->each(function ($id) use ($catalog): void {
            app(WorkspaceReportSeeder::class)->seedFor((int) $id, (int) $id, $catalog);
        });
    }
}
