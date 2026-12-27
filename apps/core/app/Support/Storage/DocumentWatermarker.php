<?php

namespace App\Support\Storage;

use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;
use Throwable;

/**
 * Applies a traceable text watermark to images (GD) and PDFs (FPDI/FPDF) on download.
 */
final class DocumentWatermarker
{
    /**
     * @return array{content: string, applied: bool}
     */
    public function watermark(string $content, string $mimeType, string $watermarkText): array
    {
        return match ($mimeType) {
            'image/png', 'image/jpeg', 'image/webp' => $this->watermarkImage($content, $mimeType, $watermarkText),
            'application/pdf' => $this->watermarkPdf($content, $watermarkText),
            default => ['content' => $content, 'applied' => false],
        };
    }

    /**
     * @return array{content: string, applied: bool}
     */
    private function watermarkImage(string $content, string $mimeType, string $watermarkText): array
    {
        if (! function_exists('imagecreatefromstring')) {
            return ['content' => $content, 'applied' => false];
        }

        $image = @imagecreatefromstring($content);

        if ($image === false) {
            return ['content' => $content, 'applied' => false];
        }

        try {
            imagealphablending($image, true);
            $width = imagesx($image);
            $height = imagesy($image);

            $shadowColor = imagecolorallocatealpha($image, 0, 0, 0, 82);
            $textColor = imagecolorallocatealpha($image, 255, 255, 255, 65);

            if ($shadowColor === false || $textColor === false) {
                return ['content' => $content, 'applied' => false];
            }

            $font = 3;
            $textWidth = imagefontwidth($font) * strlen($watermarkText);
            $textHeight = imagefontheight($font);

            $stepX = max($textWidth + 60, 220);
            $stepY = max($textHeight + 90, 120);

            for ($y = 20; $y < $height; $y += $stepY) {
                for ($x = 16; $x < $width; $x += $stepX) {
                    imagestring($image, $font, $x + 1, $y + 1, $watermarkText, $shadowColor);
                    imagestring($image, $font, $x, $y, $watermarkText, $textColor);
                }
            }

            // Ensure at least one visible stamp on very small images.
            $bottomY = max(2, $height - $textHeight - 6);
            imagestring($image, 2, 5, $bottomY + 1, $watermarkText, $shadowColor);
            imagestring($image, 2, 4, $bottomY, $watermarkText, $textColor);

            ob_start();
            $encoded = match ($mimeType) {
                'image/png' => $this->encodePng($image),
                'image/jpeg' => imagejpeg($image, null, 90),
                'image/webp' => function_exists('imagewebp') ? imagewebp($image, null, 88) : false,
                default => false,
            };
            $output = (string) ob_get_clean();

            if (! $encoded || $output === '') {
                return ['content' => $content, 'applied' => false];
            }

            return ['content' => $output, 'applied' => true];
        } finally {
            imagedestroy($image);
        }
    }

    private function encodePng(\GdImage $image): bool
    {
        imagesavealpha($image, true);

        return imagepng($image, null, 6);
    }

    /**
     * @return array{content: string, applied: bool}
     */
    private function watermarkPdf(string $content, string $watermarkText): array
    {
        if (! class_exists(Fpdi::class) || ! class_exists(StreamReader::class)) {
            return ['content' => $content, 'applied' => false];
        }

        try {
            $pdf = new Fpdi;
            $pdf->SetAutoPageBreak(false);
            $pageCount = $pdf->setSourceFile(StreamReader::createByString($content));

            if ($pageCount < 1) {
                return ['content' => $content, 'applied' => false];
            }

            $asciiWatermark = $this->toLatin1($watermarkText);

            for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                $templateId = $pdf->importPage($pageNo);
                $size = $pdf->getTemplateSize($templateId);

                if (! is_array($size)) {
                    return ['content' => $content, 'applied' => false];
                }

                $orientation = $size['width'] > $size['height'] ? 'L' : 'P';
                $pdf->AddPage($orientation, [$size['width'], $size['height']]);
                $pdf->useTemplate($templateId);

                $pdf->SetFont('Helvetica', 'B', 9);
                $pdf->SetTextColor(130, 130, 130);

                // Top and bottom repeating watermark bands.
                $pdf->SetXY(6, 4);
                $pdf->Cell($size['width'] - 12, 6, $asciiWatermark, 0, 0, 'C');

                $pdf->SetXY(6, max(10, $size['height'] - 10));
                $pdf->Cell($size['width'] - 12, 6, $asciiWatermark, 0, 0, 'C');
            }

            $output = $pdf->Output('S');

            if (! is_string($output) || ! str_starts_with($output, '%PDF-')) {
                return ['content' => $content, 'applied' => false];
            }

            return ['content' => $output, 'applied' => true];
        } catch (Throwable) {
            // Gracefully fall back if the source PDF uses an unsupported compression filter.
            return ['content' => $content, 'applied' => false];
        }
    }

    private function toLatin1(string $text): string
    {
        $converted = @iconv('UTF-8', 'ISO-8859-1//TRANSLIT//IGNORE', $text);

        return is_string($converted) && $converted !== '' ? $converted : preg_replace('/[^\x20-\x7E]/', '', $text) ?? '';
    }
}
