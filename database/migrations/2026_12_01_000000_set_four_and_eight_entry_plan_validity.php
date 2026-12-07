<?php

use App\Actions\Audit\RecordAudit;
use App\Enums\AuditAction;
use App\Support\EntryPassValidity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('membership_catalog_states')->where('id', 1)->lockForUpdate()->sole();
            $plans = DB::table('membership_plans')->where('kind', 'entries')->whereIn('included_entries', [4, 8])->orderBy('id')->lockForUpdate()->get();
            foreach ($plans as $plan) {
                $months = EntryPassValidity::months((int) $plan->included_entries);
                $description = $plan->description === 'Karnet wejściowy bez ograniczenia czasowego — do wykorzystania wejść.' ? null : $plan->description;
                if ($plan->duration_months === $months && $description === $plan->description) {
                    continue;
                }
                DB::table('membership_plans')->where('id', $plan->id)->update([
                    'duration_months' => $months, 'description' => $description,
                    'revision' => $plan->revision + 1, 'updated_at' => now(),
                ]);
                $fields = ['duration_months', ...($description === $plan->description ? [] : ['description'])];
                app(RecordAudit::class)->handle(AuditAction::PlanUpdated, $plan->id, null,
                    ['duration_months' => $plan->duration_months], ['duration_months' => $months], ['changed_fields' => $fields]);
            }
        });
    }

    public function down(): void
    {
        // Catalog edits are not reverted automatically: purchases may already reference them.
    }
};
