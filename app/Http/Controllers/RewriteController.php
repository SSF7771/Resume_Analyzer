<?php

namespace App\Http\Controllers;

use App\Models\Resume;
use App\Models\Analysis;
use App\Models\ResumeVersion;
use App\Services\ResumeParserService;
use App\Services\ResumeService;
use Illuminate\Http\Request;

class RewriteController extends Controller
{
    public function store(Resume $resume, Request $request, ResumeService $logic, ResumeParserService $parser)
    {
        $analysis = Analysis::findOrFail($request->analysis_id);
        $baseVersion = $resume->versions()->findOrFail($analysis->version_id);

        // Filter selected rewrites
        $allRewrites = $analysis->bullet_rewrites;
        $rewrites = $request->has('rewrite_ids')
            ? collect($allRewrites)->filter(fn($r, $i) => in_array((string) ($r['id'] ?? $r['_id'] ?? $i), $request->rewrite_ids))->toArray()
            : $allRewrites;

        // Surgically patch the structured sections (PRESERVES all un-rewritten bullets)
        $finalParsed = $logic->patchSections($baseVersion->parsed_sections, $rewrites);

        // Update raw_text so it stays in sync for diffing/exporting
        $newRaw = $logic->applyRewrites($baseVersion->raw_text, $rewrites);

        // Calculate dynamic version number
        $latestExistingVersion = $resume->versions()->orderBy('version_number', 'desc')->first();
        $newVersionNumber = $latestExistingVersion ? ((int) $latestExistingVersion->version_number + 1) : 1;

        // Create the new version
        $newVersion = ResumeVersion::create([
            'resume_id' => $resume->id,
            'version_number' => $newVersionNumber,
            'label' => $request->label ?? "V{$newVersionNumber}",
            'raw_text' => $newRaw,
            'parsed_sections' => $finalParsed, // <-- Uses the surgical patch directly!
            'source_type' => 'rewrite',
            'parent_version_id' => $baseVersion->id,
        ]);

        $resume->update([
            'latest_version_number' => $newVersionNumber,
            'current_version_id' => $newVersion->id
        ]);

        return response()->json(['success' => true, 'version' => $newVersion], 201);
    }
}