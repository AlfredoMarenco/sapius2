<?php

namespace App\Models\Communications;

use App\Services\Communications\CommunicationsStorageService;
use Illuminate\Database\Eloquent\Model;

class CommunicationVisualSetting extends Model
{
    protected $table = 'communication_visual_settings';

    protected $fillable = [
        'logo_url',
        'primary_color',
        'accent_color',
        'background_color',
        'surface_color',
        'text_color',
        'font_family',
        'header_title',
        'header_subtitle',
        'show_accent_bar',
        'show_header_badge',
        'header_badge_text',
        'banner_image_url',
        'signature_html',
        'footer_html',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'show_accent_bar' => 'boolean',
            'show_header_badge' => 'boolean',
            'updated_by' => 'integer',
        ];
    }

    public function getConnectionName(): string
    {
        app(CommunicationsStorageService::class)->ensureStorageReady();

        return CommunicationsStorageService::CONNECTION_NAME;
    }
}
