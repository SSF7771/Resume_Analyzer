<?php

namespace App\Services;

use Gemini\Enums\ResponseMimeType;
use Gemini\Laravel\Facades\Gemini;
use Gemini\Data\GenerationConfig;
use Illuminate\Support\Facades\Log;

class ResumeParserService
{
    private function getEmptyStructure(): array
    {
        return [
            'basics' => ['name' => '', 'title' => '', 'location' => '', 'email' => '', 'phone' => '', 'links' => []],
            'summary' => '', 'experience' => [], 'education' => [], 'skills' => [], 
            'projects' => [], 'certifications' => [], 'languages' => [], 'interests' => []
        ];
    }

    public function parse(string $rawText): array
    {
        $prompt = $this->buildPrompt($rawText);

        // Implement a simple retry loop
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            try {
                $response = Gemini::generativeModel(config('services.gemini.model', 'gemini-2.5-flash'))
                    ->withGenerationConfig(new GenerationConfig(
                        responseMimeType: ResponseMimeType::APPLICATION_JSON,
                        temperature: 0.1,
                    ))->generateContent($prompt);

                $text = $response->text();

                $jsonString = preg_replace('/^```json\s*|\s*```$/', '', trim($text));
            
                return json_decode($jsonString, true) ?? $this->getEmptyStructure();

            } catch (\Exception $e) {
                Log::warning("AI Parse attempt $attempt failed: " . $e->getMessage());
                if ($attempt === 2)
                    return $this->getEmptyStructure();
            }
        }

        return $this->getEmptyStructure();
    }

    private function buildPrompt(string $rawText): string
    {
        return <<<EOT
        You are a resume parser. The input is text extracted from a PDF - lines may be jumbled or out of natural reading order.

        Return a valid JSON object matching EXACTLY this structure:
        {
        "basics": {
            "name": "Full Name",
            "title": "Professional Title / Headline",
            "location": "City, State or Country",
            "email": "Email address",
            "phone": "Phone number",
            "links": [
            { "label": "LinkedIn / Portfolio / GitHub", "url": "https://..." }
            ]
        },
        "summary": "Professional summary paragraph or empty string",
        "experience": [
            {
            "company": "Company Name",
            "role": "Job Title",
            "location": "City, State",
            "period": "Start Date — End Date",
            "bullet_points": [
                "First bullet point verbatim",
                "Second bullet point verbatim"
            ]
            }
        ],
        "education": [
            {
            "degree": "Degree or Certificate Name",
            "school": "University or College",
            "location": "City, State",
            "period": "Dates attended",
            "details": "GPA, honors, or coursework"
            }
        ],
        "skills": ["Skill 1", "Skill 2"],
        "projects": [
            {
            "name": "Project Name",
            "description": "One-sentence description",
            "tech": ["Tech 1", "Tech 2"],
            "links": [{ "label": "Demo", "url": "https://..." }]
            }
        ],
        "certifications": [
            {
            "name": "Certification Name",
            "issuer": "Issuing Organization",
            "year": "Year or date"
            }
        ],
        "languages": ["Language 1", "Language 2"],
        "interests": ["Interest 1"]
        }

        RULES:
        - Be conservative: omit fields that are not clearly present. Use empty strings/arrays where missing.
        - Do not invent or paraphrase - extract verbatim where possible.
        - Each experience bullet should read as a complete sentence.
        - Preserve original date formats (e.g. 'Jan 2022 - Dec 2023').

        RESUME TEXT:
        {$rawText}
        EOT;
    }
}