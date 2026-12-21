<?php

namespace App\Services;

/* Replaces: hrms-java/.../util/EmailUtility.getGlosevLogoBase64 (used by the client-side PDF export). */
class PdfExport
{
    /** The logo as a data URI, cropped to its visible part. */
    public static function logoBase64(): string
    {
        static $logo = null;

        if ($logo !== null) {
            return $logo;
        }

        $path = public_path('assets/img/Glosev-logo.png');

        if (! is_file($path)) {
            return $logo = '';
        }

        $png = file_get_contents($path);

        if (function_exists('imagecreatefrompng') && ($image = @imagecreatefrompng($path))
            && imagesx($image) >= 272 && imagesy($image) >= 144) {
            $cropped = imagecrop($image, ['x' => 28, 'y' => 53, 'width' => 244, 'height' => 91]);
            imagesavealpha($cropped, true);
            ob_start();
            imagepng($cropped);
            $png = ob_get_clean();
        }

        return $logo = 'data:image/png;base64,'.base64_encode($png);
    }
}
