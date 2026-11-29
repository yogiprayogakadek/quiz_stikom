<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_settings')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->string('site_name')->default('RuangKuis')->change();
                $table->string('site_tagline')->default('Platform kuis dan ujian terawasi untuk berbagai organisasi')->change();
            });

            DB::table('app_settings')
                ->where('site_name', 'STIKOM Quiz')
                ->update(['site_name' => 'RuangKuis']);

            DB::table('app_settings')
                ->where('site_tagline', 'Kuis kelas yang cepat dan terpantau')
                ->update(['site_tagline' => 'Platform kuis dan ujian terawasi untuk berbagai organisasi']);
        }

        if (! Schema::hasTable('organizations') || ! Schema::hasTable('organization_settings')) {
            return;
        }

        $legacyLogo = public_path('logo.png');
        if (! is_file($legacyLogo)) {
            return;
        }

        $stikomOrganizations = DB::table('organizations')
            ->whereRaw('LOWER(name) LIKE ?', ['%stikom%'])
            ->orWhereRaw('LOWER(slug) LIKE ?', ['%stikom%'])
            ->pluck('id');

        if ($stikomOrganizations->isEmpty()) {
            return;
        }

        $targetPath = 'branding/stikom-workspace-logo.png';
        if (! Storage::disk('public')->exists($targetPath)) {
            Storage::disk('public')->put($targetPath, (string) file_get_contents($legacyLogo));
        }

        $now = now();
        foreach ($stikomOrganizations as $organizationId) {
            $existing = DB::table('organization_settings')
                ->where('organization_id', $organizationId)
                ->first();

            if ($existing === null) {
                DB::table('organization_settings')->insert([
                    'organization_id' => $organizationId,
                    'logo_path' => $targetPath,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } elseif (empty($existing->logo_path)) {
                DB::table('organization_settings')
                    ->where('id', $existing->id)
                    ->update([
                        'logo_path' => $targetPath,
                        'updated_at' => $now,
                    ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('app_settings')) {
            Schema::table('app_settings', function (Blueprint $table) {
                $table->string('site_name')->default('STIKOM Quiz')->change();
                $table->string('site_tagline')->default('Kuis kelas yang cepat dan terpantau')->change();
            });
        }
    }
};
