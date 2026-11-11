<?php

namespace App\Notifications;

use App\Models\ReportExport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\DatabaseMessage;
use Illuminate\Notifications\Notification;

class ReportExportReady extends Notification
{
    use Queueable;

    public function __construct(public ReportExport $export) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): DatabaseMessage
    {
        return new DatabaseMessage([
            'title' => 'Report ready to download',
            'message' => $this->export->title.' ('.strtoupper($this->export->format).') is ready in Export Center.',
            'url' => route('property.exports.index'),
            'export_id' => $this->export->id,
        ]);
    }
}
