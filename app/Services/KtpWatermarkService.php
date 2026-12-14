<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class KtpWatermarkService
{
    /**
     * Menyimpan foto KTP dengan watermark nama toko (UU PDP) ke disk target (S3/lokal).
     */
    public function storeWatermarked(UploadedFile $file, string $storeName, ?string $disk = null): string
    {
        $disk = $disk ?: StorageHelper::disk();
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'])) {
            $extension = 'jpg';
        }

        $fileName = 'identity_guarantees/'.Str::random(40).'.'.$extension;

        if (! extension_loaded('gd')) {
            return $file->store('identity_guarantees', $disk);
        }

        try {
            $imageContent = file_get_contents($file->getRealPath());
            if (! $imageContent) {
                return $file->store('identity_guarantees', $disk);
            }

            $image = @imagecreatefromstring($imageContent);
            if (! $image) {
                return $file->store('identity_guarantees', $disk);
            }

            $width = imagesx($image);
            $height = imagesy($image);

            $cleanStoreName = strtoupper(trim($storeName));
            $watermarkText = 'HANYA UNTUK VERIFIKASI SEWA DI '.$cleanStoreName;
            $subText = 'RENTALBASE • UU PDP NO. 27/2022 • '.date('d/m/Y');

            imagealphablending($image, true);
            imagesavealpha($image, true);

            $bannerHeight = max(45, (int) ($height * 0.18));
            $bannerY = (int) (($height - $bannerHeight) / 2);

            $bannerColor = imagecolorallocatealpha($image, 15, 23, 42, 45);
            imagefilledrectangle($image, 0, $bannerY, $width, $bannerY + $bannerHeight, $bannerColor);

            $lineColor = imagecolorallocatealpha($image, 249, 115, 22, 20);
            imageline($image, 0, $bannerY, $width, $bannerY, $lineColor);
            imageline($image, 0, $bannerY + $bannerHeight, $width, $bannerY + $bannerHeight, $lineColor);

            $textColor = imagecolorallocate($image, 255, 255, 255);
            $shadowColor = imagecolorallocatealpha($image, 0, 0, 0, 30);

            $font = 5;
            $charWidth = imagefontwidth($font);
            $charHeight = imagefontheight($font);

            $textWidth = strlen($watermarkText) * $charWidth;
            $textX = max(8, (int) (($width - $textWidth) / 2));
            $textY = (int) ($bannerY + ($bannerHeight / 2) - $charHeight + 2);

            imagestring($image, $font, $textX + 1, $textY + 1, $watermarkText, $shadowColor);
            imagestring($image, $font, $textX, $textY, $watermarkText, $textColor);

            $fontSub = 3;
            $charWidthSub = imagefontwidth($fontSub);
            $subWidth = strlen($subText) * $charWidthSub;
            $subX = max(8, (int) (($width - $subWidth) / 2));
            $subY = $textY + $charHeight + 4;

            $subColor = imagecolorallocate($image, 254, 215, 170);
            imagestring($image, $fontSub, $subX + 1, $subY + 1, $subText, $shadowColor);
            imagestring($image, $fontSub, $subX, $subY, $subText, $subColor);

            ob_start();
            if ($extension === 'png') {
                imagepng($image, null, 8);
            } elseif ($extension === 'webp') {
                imagewebp($image, null, 85);
            } else {
                imagejpeg($image, null, 85);
            }
            $watermarkedBytes = ob_get_clean();
            imagedestroy($image);

            if (! empty($watermarkedBytes)) {
                Storage::disk($disk)->put($fileName, $watermarkedBytes);

                return $fileName;
            }

            return $file->store('identity_guarantees', $disk);
        } catch (\Throwable $e) {
            return $file->store('identity_guarantees', $disk);
        }
    }
}
