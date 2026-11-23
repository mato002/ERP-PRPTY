<?php

namespace App\Http\Controllers\Property\Agent;

use App\Jobs\GenerateReportExport;
use App\Models\ReportExport;
use App\Models\ReportExportAudit;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Support\TabularExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController
{
    public function index(Request $request)
    {
        $exports = ReportExport::query()->where('user_id', $request->user()->id)->latest()->paginate(25);

        return property_view('property.agent.exports.index', compact('exports'));
    }

    public function queue(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'format' => ['required', 'in:csv,xls,xlsx,pdf,word'],
            'headers' => ['required', 'array', 'min:1', 'max:40'],
            'headers.*' => ['string', 'max:120'],
            'rows' => ['required', 'array', 'max:10000'],
            'rows.*' => ['array', 'max:40'],
            'filters' => ['nullable', 'array'],
        ]);
        $user = $request->user();
        $filters = $data['filters'] ?? $request->query();
        $export = ReportExport::create([
            'user_id' => $user->id, 'title' => $data['title'], 'format' => $data['format'],
            'filters' => $filters, 'status' => 'queued', 'disk' => 'local', 'expires_at' => now()->addDays(7),
        ]);
        ReportExportAudit::create([
            'report_export_id' => $export->id, 'user_id' => $user->id, 'action' => 'requested',
            'ip_address' => $request->ip(), 'details' => ['format' => $data['format'], 'filters' => $filters],
        ]);
        GenerateReportExport::dispatch($export->id, 'report-export-'.$export->id, array_values($data['headers']), array_values($data['rows']), ['title' => $data['title'], 'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord()]);

        return redirect()->route('property.exports.index')->with('success', 'Your report is generating in the background. It will appear here when ready.');
    }

    public function download(Request $request, ReportExport $export): StreamedResponse
    {
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
        abort_unless((int) $export->user_id === (int) $request->user()->id || ($ownerIds !== [] && (int) data_get($export->filters, 'agent_user_id') === (int) AgentWorkspaceScope::currentAgentUserId()), 404);
        abort_unless($export->status === 'ready' && $export->path && $export->expires_at->isFuture(), 404);
        abort_unless(Storage::disk($export->disk)->exists($export->path), 404);
        $export->update(['downloaded_at' => now()]);
        ReportExportAudit::create(['report_export_id' => $export->id, 'user_id' => $request->user()->id, 'action' => 'downloaded', 'ip_address' => $request->ip()]);

        return Storage::disk($export->disk)->download($export->path, basename($export->path));
    }
}
