<?php

namespace App\Services;

class ResumeService
{
    /**
     * Reconstructs raw text from structured sections so AI analysis and diffs stay 100% in sync.
     */
    public function sectionsToRawText(array $sections): string
    {
        $lines = [];

        // Basics
        $b = $sections['basics'] ?? [];
        if (!empty($b['name']))
            $lines[] = $b['name'];

        if (!empty($b['title']))
            $lines[] = $b['title'];

        $contact = array_filter([$b['email'] ?? null, $b['phone'] ?? null, $b['location'] ?? null]);
        if (!empty($contact))
            $lines[] = implode(' · ', $contact);

        // Summary
        if (!empty($sections['summary']))
            $lines[] = "\nSUMMARY\n" . trim($sections['summary']);

        // Experience
        if (!empty($sections['experience']) && is_array($sections['experience'])) {
            $lines[] = "\nEXPERIENCE";
            foreach ($sections['experience'] as $exp) {
                $roleLine = ($exp['role'] ?? '') . (!empty($exp['company']) ? ' — ' . $exp['company'] : '');
                if (!empty($exp['period']))
                    $roleLine .= " ({$exp['period']})";
                $lines[] = $roleLine;

                $bullets = $exp['bullet_points'] ?? $exp['bullets'] ?? [];
                foreach ($bullets as $bullet) {
                    $lines[] = "• " . trim($bullet);
                }
            }
        }

        // Education
        if (!empty($sections['education']) && is_array($sections['education'])) {
            $lines[] = "\nEDUCATION";
            foreach ($sections['education'] as $edu) {
                $lines[] = ($edu['degree'] ?? '') . (!empty($edu['school']) ? ' — ' . $edu['school'] : '') . (!empty($edu['period']) ? " ({$edu['period']})" : '');
            }
        }

        // Skills
        if (!empty($sections['skills']) && is_array($sections['skills'])) 
            $lines[] = "\nSKILLS\n" . implode(', ', $sections['skills']);
        
        // Projects & Certifications
        if (!empty($sections['projects']) && is_array($sections['projects'])) {
            $lines[] = "\nPROJECTS";
            foreach ($sections['projects'] as $p) {
                $lines[] = ($p['name'] ?? '') . ': ' . ($p['description'] ?? '');
            }
        }

        return implode("\n", $lines);
    }

    public function applyRewrites(string $rawText, array $rewrites): string
    {
        $result = $rawText;

        foreach ($rewrites as $r) {
            if (empty($r['original']) || empty($r['rewritten'])) {
                continue;
            }

            $original = trim($r['original']);
            $rewritten = trim($r['rewritten']);

            // Try exact match first
            if (str_contains($result, $original)) {
                $result = str_replace($original, $rewritten, $result);
                continue;
            }

            // Fallback: Build a flexible regex pattern that ignores 
            // line breaks, tabs, and variable spacing between words.
            $words = preg_split('/\s+/', $original);
            $escapedWords = array_map('preg_quote', $words);

            // Matches any sequence of whitespace (including newlines) between words
            $flexiblePattern = '/' . implode('\s+', $escapedWords) . '/ui';

            $result = preg_replace($flexiblePattern, $rewritten, $result, 1, $count);

            if ($count > 0)
                \Log::info("Rewrite matched via flexible whitespace fallback for: " . substr($original, 0, 30) . "...");
            else
                \Log::warning("Rewrite completely failed match for: " . $original);
        }

        return $result;
    }

    public function patchSections(array $sections, array $rewrites): array
    {
        if (empty($sections))
            return [];

        $patched = $sections;

        foreach ($rewrites as $r) {
            $original = trim($r['original'] ?? '');
            $rewritten = trim($r['rewritten'] ?? '');

            if (empty($original) || empty($rewritten))
                continue;

            if (isset($patched['experience']) && is_array($patched['experience'])) {
                foreach ($patched['experience'] as &$exp) {
                    if (isset($exp['bullet_points']) && is_array($exp['bullet_points'])) {
                        $exp['bullet_points'] = array_map(function ($bullet) use ($r, $original) {
                            $cleanBullet = preg_replace('/\s+/', ' ', trim($bullet));
                            $cleanOriginal = preg_replace('/\s+/', ' ', $original);

                            // Match normalized strings
                            if ($cleanBullet === $cleanOriginal) {
                                return $r['rewritten'];
                            }

                            // Fallback: case-insensitive or partial normalization check if needed
                            if (str_contains(strtolower($cleanBullet), strtolower($cleanOriginal)))
                                return $r['rewritten'];

                            return $bullet;
                        }, $exp['bullet_points']);
                    }
                }
            }
        }
        return $patched;
    }
}