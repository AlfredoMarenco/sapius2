<?php

use App\Models\PublicSiteSetting;
use App\Services\PublicSiteSettingsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('public_site_settings')) {
            return;
        }

        $record = PublicSiteSetting::where('group_key', 'legal')->first();
        if (! $record) {
            return;
        }

        $payload = is_array($record->payload) ? $record->payload : [];
        $termsSections = $payload['terms']['sections'] ?? [];

        if (count($termsSections) <= 4) {
            $record->payload = PublicSiteSettingsService::getDefaults()['legal'];
            $record->save();
        }
    }

    public function down(): void
    {
        // No se revierten textos legales para preservar el cumplimiento normativo.
    }
};
