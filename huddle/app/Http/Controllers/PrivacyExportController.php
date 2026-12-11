<?php

namespace App\Http\Controllers;

use App\Models\PrivacyExport;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PrivacyExportController extends Controller
{
    public function __invoke(Request $request, PrivacyExport $privacyExport, AuditLogger $audit): StreamedResponse
    {
        abort_unless($request->user()?->can('gdpr.manage'), 403);
        abort_unless($privacyExport->reviewed_at !== null, 403);
        abort_unless(Storage::disk('local')->exists($privacyExport->stored_path), 404);

        if ($privacyExport->disclosed_at === null) {
            $privacyExport->forceFill(['disclosed_at' => now()])->save();
        }

        $audit->record($request->user(), 'privacy.package_downloaded', $privacyExport, [
            'member_id' => $privacyExport->member_id,
        ]);

        return Storage::disk('local')->download(
            $privacyExport->stored_path,
            'privacy-review-package-'.$privacyExport->id.'.json',
        );
    }
}
