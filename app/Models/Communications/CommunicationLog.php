<?php

namespace App\Models\Communications;

use App\Services\Communications\CommunicationsStorageService;
use Illuminate\Database\Eloquent\Model;

class CommunicationLog extends Model
{
    protected $table = 'communication_logs';

    protected $fillable = [
        'status',
        'template_id',
        'template_name',
        'student_user_id',
        'recipient_name',
        'recipient_email',
        'subject',
        'body_html',
        'rendered_html',
        'variables_payload_json',
        'admin_user_id',
        'admin_name',
        'admin_email',
        'mailer_used',
        'error_message',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'template_id' => 'integer',
            'student_user_id' => 'integer',
            'variables_payload_json' => 'array',
            'admin_user_id' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function getConnectionName(): string
    {
        app(CommunicationsStorageService::class)->ensureStorageReady();

        return CommunicationsStorageService::CONNECTION_NAME;
    }
}
