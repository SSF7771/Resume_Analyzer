<?php

namespace App\Services;

use Gemini\Data\Blob;
use Gemini\Enums\MimeType;
use Gemini\Laravel\Facades\Gemini;
use Smalot\PdfParser\Parser;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class PdfService
{
    public function extract(string $filePath): array
    {
        $mime = mime_content_type($filePath);
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

        $text = '';
        $meta = ['numPages' => 1];

        try {
            // PDF Files
            if ($extension === 'pdf' || $mime === 'application/pdf') {
                $parser = new Parser();
                $pdf = $parser->parseFile($filePath);
                $text = trim($pdf->getText());
                $meta['numPages'] = $pdf->getDetails()['Pages'] ?? 1;
            }
            // Word Document (.docx)
            elseif ($extension === 'docx')
                $text = $this->extractDocx($filePath);

            // Legacy Word (.doc)
            elseif ($extension === 'doc')
                $text = $this->extractDoc($filePath);

            // Images (JPG, PNG, WEBP) - Use Gemini Multimodal OCR
            elseif (str_starts_with($mime, 'image/') || in_array($extension, ['jpg', 'jpeg', 'png', 'webp']))
                $text = $this->extractImageViaGemini($filePath, $mime);

            $text = trim($text);

            if (empty($text) || strlen($text) < 30) {
                throw ValidationException::withMessages([
                    'file' => 'Could not extract readable text from this file. Please ensure it contains readable text.',
                ]);
            }

            return [
                'text' => $text,
                'meta' => $meta,
            ];

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw ValidationException::withMessages([
                'file' => 'Failed to process file: ' . $e->getMessage(),
            ]);
        }
    }

    // Pure PHP DOCX extraction (No external libraries needed)
    private function extractDocx(string $filePath): string
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) === true) {
            $xml = $zip->getFromName('word/document.xml');
            $zip->close();
            if ($xml) {
                // Strip XML tags while converting paragraph/break tags to newlines
                $xml = preg_replace('/<\/w:p>/', "\n", $xml);
                $xml = preg_replace('/<\/w:r>/', " ", $xml);
                return trim(strip_tags($xml));
            }
        }
        return '';
    }

    // Basic legacy .doc extractor
    private function extractDoc(string $filePath): string
    {
        $content = file_get_contents($filePath);
        $text = '';
        $lines = explode(chr(0x0D), $content);
        foreach ($lines as $line) {
            // Filter non-printable ASCII
            $clean = preg_replace('/[^a-zA-Z0-9\s\,\.\-\@\:\;\(\)\/]/', '', $line);
            if (strlen(trim($clean)) > 20) {
                $text .= trim($clean) . "\n";
            }
        }
        return $text;
    }

    // Google-gemini-php Multimodal OCR implementation
    private function extractImageViaGemini(string $filePath, string $extension): string
    {
        // Map extension to the official MimeType enum
        $mimeType = match ($extension) {
            'png'   => MimeType::IMAGE_PNG,
            'webp'  => MimeType::IMAGE_WEBP,
            default => MimeType::IMAGE_JPEG,
        };

        // Read and base64-encode the image file
        $base64Image = base64_encode(file_get_contents($filePath));

        $prompt = "You are an optical character recognition (OCR) tool. Transcribe all text from this resume image verbatim. Keep all headings, dates, company names, job titles, and bullet points in logical reading order. Output ONLY the raw transcribed text.";

        // Send text prompt + Blob object (official SDK format)
        $response = Gemini::generativeModel(config('services.gemini.model', 'gemini-2.5-flash'))
            ->generateContent([
                $prompt,
                new Blob(
                    mimeType: $mimeType,
                    data: $base64Image
                ),
            ]);

        return $response->text();
    }
}