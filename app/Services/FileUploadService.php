<?php

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class FileUploadService
{
    public function storeSelfie(UploadedFile $file, int $employeeId, int $attendanceId, string $type): string
    {
        if (! in_array($type, ['clock_in', 'clock_out'], true)) {
            throw new BusinessRuleException('Tipe foto selfie tidak valid.', 'INVALID_SELFIE_TYPE', 422);
        }

        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            throw new BusinessRuleException('File foto selfie tidak valid.', 'INVALID_SELFIE_IMAGE', 422);
        }

        $mime = $this->detectMimeType($realPath);
        if (! in_array($mime, ['image/jpeg', 'image/webp'], true)) {
            throw new BusinessRuleException('Format foto selfie harus JPEG atau WebP yang valid.', 'INVALID_SELFIE_IMAGE', 422);
        }

        $dimensions = @getimagesize($realPath);
        if ($dimensions === false) {
            throw new BusinessRuleException('File gambar selfie rusak atau tidak valid.', 'INVALID_SELFIE_IMAGE', 422);
        }

        [$width, $height] = $dimensions;
        if ($width < 320 || $height < 240 || $width > 4096 || $height > 4096) {
            throw new BusinessRuleException('Dimensi foto selfie harus antara 320x240 hingga 4096x4096 piksel.', 'INVALID_SELFIE_IMAGE', 422);
        }

        $reencoded = $this->reencodeImageToJpeg($realPath, $mime);

        $now = now('Asia/Jakarta');
        $relativePath = sprintf(
            'attendance-photos/%s/%s/%d_%d_%s_%s.jpg',
            $now->format('Y'),
            $now->format('m'),
            $employeeId,
            $attendanceId,
            $type,
            Str::uuid()->toString()
        );

        $stored = Storage::disk('local')->put($relativePath, $reencoded);
        if (! $stored) {
            throw new BusinessRuleException('Gagal menyimpan foto selfie ke penyimpanan.', 'STORAGE_WRITE_FAILED', 500);
        }

        return $relativePath;
    }

    public function storeLeaveAttachment(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();
        if (! $realPath || ! is_file($realPath)) {
            throw new BusinessRuleException('File lampiran tidak valid.', 'INVALID_ATTACHMENT', 422);
        }

        $mime = $this->detectMimeType($realPath);
        if (! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw new BusinessRuleException('Lampiran harus berupa PDF, JPG, atau PNG yang valid.', 'INVALID_ATTACHMENT', 422);
        }

        $now = now('Asia/Jakarta');
        $uuid = Str::uuid()->toString();

        if ($mime === 'application/pdf') {
            $handle = @fopen($realPath, 'rb');
            $header = $handle ? fread($handle, 5) : '';
            if ($handle) {
                fclose($handle);
            }
            if ($header !== '%PDF-') {
                throw new BusinessRuleException('File PDF tidak memiliki header yang valid.', 'INVALID_ATTACHMENT', 422);
            }

            $relativePath = sprintf('leave-docs/%s/%s/%s.pdf', $now->format('Y'), $now->format('m'), $uuid);
            $contents = file_get_contents($realPath);
            if ($contents === false || ! Storage::disk('local')->put($relativePath, $contents)) {
                throw new BusinessRuleException('Gagal menyimpan lampiran PDF.', 'STORAGE_WRITE_FAILED', 500);
            }

            return $relativePath;
        }

        $dimensions = @getimagesize($realPath);
        if ($dimensions === false || $dimensions[0] > 4096 || $dimensions[1] > 4096) {
            throw new BusinessRuleException('Gambar lampiran tidak valid atau melebihi 4096x4096 piksel.', 'INVALID_ATTACHMENT', 422);
        }

        $ext = $mime === 'image/png' ? 'png' : 'jpg';
        $reencoded = $mime === 'image/png'
            ? $this->reencodeImageToPng($realPath)
            : $this->reencodeImageToJpeg($realPath, $mime);

        $relativePath = sprintf('leave-docs/%s/%s/%s.%s', $now->format('Y'), $now->format('m'), $uuid, $ext);
        if (! Storage::disk('local')->put($relativePath, $reencoded)) {
            throw new BusinessRuleException('Gagal menyimpan lampiran gambar.', 'STORAGE_WRITE_FAILED', 500);
        }

        return $relativePath;
    }

    public function deleteIfExists(?string $path): void
    {
        if ($path && Storage::disk('local')->exists($path)) {
            try {
                Storage::disk('local')->delete($path);
            } catch (Throwable) {
                // Ignore cleanup failure
            }
        }
    }

    private function detectMimeType(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return (string) $finfo->file($path);
    }

    private function reencodeImageToJpeg(string $path, string $mime): string
    {
        $image = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };

        if (! $image) {
            throw new BusinessRuleException('Gagal memproses file gambar.', 'INVALID_SELFIE_IMAGE', 422);
        }

        ob_start();
        imagejpeg($image, null, 85);
        $binary = ob_get_clean();
        imagedestroy($image);

        if ($binary === false || $binary === '') {
            throw new BusinessRuleException('Gagal mengonversi gambar ke JPEG.', 'INVALID_SELFIE_IMAGE', 422);
        }

        return $binary;
    }

    private function reencodeImageToPng(string $path): string
    {
        $image = @imagecreatefrompng($path);
        if (! $image) {
            throw new BusinessRuleException('Gagal memproses file PNG.', 'INVALID_ATTACHMENT', 422);
        }

        ob_start();
        imagepng($image, null, 6);
        $binary = ob_get_clean();
        imagedestroy($image);

        if ($binary === false || $binary === '') {
            throw new BusinessRuleException('Gagal mengonversi gambar PNG.', 'INVALID_ATTACHMENT', 422);
        }

        return $binary;
    }
}
