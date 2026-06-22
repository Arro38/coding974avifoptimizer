<?php
/**
 * Override ImageManager to use Imagick instead of GD for better performance and AVIF support
 */
class ImageManager extends ImageManagerCore
{
    /**
     * MIME types supported including AVIF
     */
    public const MIME_TYPE_SUPPORTED = [
        'image/gif',
        'image/jpg',
        'image/jpeg',
        'image/pjpeg',
        'image/png',
        'image/x-png',
        'image/webp',
        'image/avif',
        'image/svg+xml',
        'image/svg',
    ];

    /**
     * Extensions supported including AVIF
     */
    public const EXTENSIONS_SUPPORTED = [
        'gif',
        'jpg',
        'jpeg',
        'jpe',
        'png',
        'webp',
        'avif',
    ];

    /**
     * Resize an image using Imagick (faster and better quality than GD)
     */
    public static function resize(
        $sourceFile,
        $destinationFile,
        $destinationWidth = null,
        $destinationHeight = null,
        $destinationFileType = 'jpg',
        $forceType = false,
        &$error = 0,
        &$targetWidth = null,
        &$targetHeight = null,
        $quality = 5,
        &$sourceWidth = null,
        &$sourceHeight = null
    ) {
        // Use Imagick if available, fallback to GD
        if (extension_loaded('imagick')) {
            return self::resizeWithImagick(
                $sourceFile,
                $destinationFile,
                $destinationWidth,
                $destinationHeight,
                $destinationFileType,
                $forceType,
                $error,
                $targetWidth,
                $targetHeight,
                $quality,
                $sourceWidth,
                $sourceHeight
            );
        }

        // Fallback to parent GD implementation
        return parent::resize(
            $sourceFile,
            $destinationFile,
            $destinationWidth,
            $destinationHeight,
            $destinationFileType,
            $forceType,
            $error,
            $targetWidth,
            $targetHeight,
            $quality,
            $sourceWidth,
            $sourceHeight
        );
    }

    /**
     * Cache de la source décodée : lors d'un upload, resize() est appelé ~10 fois
     * (5 formats JPEG + 5 AVIF) sur la MÊME image source. On la décode une seule
     * fois et on clone les pixels (≈20 ms) au lieu de re-décoder le JPEG (≈450 ms).
     * Cache statique = vit uniquement le temps de la requête PHP.
     */
    protected static function getSourceImagick($sourceFile)
    {
        static $cachedPath = null;
        static $cachedMtime = null;
        static $cachedImagick = null;

        $mtime = @filemtime($sourceFile);

        if ($cachedImagick !== null && $cachedPath === $sourceFile && $cachedMtime === $mtime) {
            return clone $cachedImagick;
        }

        if ($cachedImagick !== null) {
            $cachedImagick->clear();
            $cachedImagick->destroy();
            $cachedImagick = null;
        }

        $cachedImagick = new Imagick($sourceFile);
        $cachedPath = $sourceFile;
        $cachedMtime = $mtime;

        return clone $cachedImagick;
    }

    /**
     * Resize image using Imagick library
     */
    protected static function resizeWithImagick(
        $sourceFile,
        $destinationFile,
        $destinationWidth = null,
        $destinationHeight = null,
        $destinationFileType = 'jpg',
        $forceType = false,
        &$error = 0,
        &$targetWidth = null,
        &$targetHeight = null,
        $quality = 5,
        &$sourceWidth = null,
        &$sourceHeight = null
    ) {
        clearstatcache(true, $sourceFile);

        // Check if original file exists
        if (!file_exists($sourceFile) || !filesize($sourceFile)) {
            $error = self::ERROR_FILE_NOT_EXIST;
            return false;
        }

        try {
            $imagick = self::getSourceImagick($sourceFile);

            // Get original dimensions
            $sourceWidth = $imagick->getImageWidth();
            $sourceHeight = $imagick->getImageHeight();

            if (!$sourceWidth) {
                $error = self::ERROR_FILE_WIDTH;
                return false;
            }

            // Handle EXIF orientation
            $orientation = $imagick->getImageOrientation();
            switch ($orientation) {
                case Imagick::ORIENTATION_BOTTOMRIGHT:
                    $imagick->rotateImage(new ImagickPixel(), 180);
                    break;
                case Imagick::ORIENTATION_RIGHTTOP:
                    $imagick->rotateImage(new ImagickPixel(), 90);
                    $tmp = $sourceWidth;
                    $sourceWidth = $sourceHeight;
                    $sourceHeight = $tmp;
                    break;
                case Imagick::ORIENTATION_LEFTBOTTOM:
                    $imagick->rotateImage(new ImagickPixel(), -90);
                    $tmp = $sourceWidth;
                    $sourceWidth = $sourceHeight;
                    $sourceHeight = $tmp;
                    break;
            }
            $imagick->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);

            if (!$destinationWidth) {
                $destinationWidth = $sourceWidth;
            }
            if (!$destinationHeight) {
                $destinationHeight = $sourceHeight;
            }

            // Adjust file type based on PS_IMAGE_QUALITY setting
            if (!$forceType && $destinationFileType === 'jpg') {
                $imageQuality = Configuration::get('PS_IMAGE_QUALITY');
                if ($imageQuality == 'png_all') {
                    $destinationFileType = 'png';
                } elseif ($imageQuality == 'png' && $imagick->getImageMimeType() != 'image/jpeg') {
                    $destinationFileType = 'png';
                }
            }

            // Calculate resize dimensions
            $widthDiff = $destinationWidth / $sourceWidth;
            $heightDiff = $destinationHeight / $sourceHeight;

            $psImageGenerationMethod = Configuration::get('PS_IMAGE_GENERATION_METHOD');
            if ($widthDiff > 1 && $heightDiff > 1) {
                $nextWidth = $sourceWidth;
                $nextHeight = $sourceHeight;
            } else {
                if ($psImageGenerationMethod == 2 || (!$psImageGenerationMethod && $widthDiff > $heightDiff)) {
                    $nextHeight = $destinationHeight;
                    $nextWidth = round(($sourceWidth * $nextHeight) / $sourceHeight);
                    $destinationWidth = (int) (!$psImageGenerationMethod ? $destinationWidth : $nextWidth);
                } else {
                    $nextWidth = $destinationWidth;
                    $nextHeight = round($sourceHeight * $destinationWidth / $sourceWidth);
                    $destinationHeight = (int) (!$psImageGenerationMethod ? $destinationHeight : $nextHeight);
                }
            }

            $targetWidth = $destinationWidth;
            $targetHeight = $destinationHeight;

            // Create canvas with background
            $canvas = new Imagick();

            // Set background color based on destination type
            if (in_array($destinationFileType, ['png', 'webp', 'avif'])) {
                $canvas->newImage($destinationWidth, $destinationHeight, new ImagickPixel('transparent'));
            } else {
                $canvas->newImage($destinationWidth, $destinationHeight, new ImagickPixel('white'));
            }

            // Resize the image
            // Pré-réduction rapide (point sampling) quand la source est >3x plus
            // grande que la cible : le Lanczos (coûteux) ne travaille plus que sur
            // une image 2x la cible au lieu de la pleine résolution (12 Mpx).
            // Qualité finale identique, ~10x plus rapide sur les photos de shooting.
            if ($nextWidth > 0 && $nextHeight > 0 && $sourceWidth > 3 * $nextWidth && $sourceHeight > 3 * $nextHeight) {
                $imagick->sampleImage((int) ($nextWidth * 2), (int) ($nextHeight * 2));
            }
            $imagick->resizeImage((int) $nextWidth, (int) $nextHeight, Imagick::FILTER_LANCZOS, 1);

            // Center the image on canvas
            $x = (int) (($destinationWidth - $nextWidth) / 2);
            $y = (int) (($destinationHeight - $nextHeight) / 2);
            $canvas->compositeImage($imagick, Imagick::COMPOSITE_OVER, $x, $y);

            // Set format and quality
            self::writeImagick($destinationFileType, $canvas, $destinationFile);

            $imagick->clear();
            $imagick->destroy();
            $canvas->clear();
            $canvas->destroy();

            return true;

        } catch (Exception $e) {
            error_log('Imagick resize error: ' . $e->getMessage());
            $error = self::ERROR_MEMORY_LIMIT;
            return false;
        }
    }

    /**
     * Write image using Imagick
     */
    protected static function writeImagick($type, $imagick, $filename)
    {
        static $psPngQuality = null;
        static $psJpegQuality = null;
        static $psWebpQuality = null;
        static $psAvifQuality = null;

        if ($psPngQuality === null) {
            $psPngQuality = Configuration::get('PS_PNG_QUALITY');
        }
        if ($psJpegQuality === null) {
            $psJpegQuality = Configuration::get('PS_JPEG_QUALITY');
        }
        if ($psWebpQuality === null) {
            $psWebpQuality = Configuration::get('PS_WEBP_QUALITY');
        }
        if ($psAvifQuality === null) {
            $psAvifQuality = Configuration::get('PS_AVIF_QUALITY');
        }

        $success = false;

        switch ($type) {
            case 'gif':
                $imagick->setImageFormat('gif');
                $success = $imagick->writeImage($filename);
                break;

            case 'png':
                $quality = ($psPngQuality === false ? 7 : $psPngQuality);
                $imagick->setImageFormat('png');
                // PNG quality in Imagick: 0-9 (0 = no compression, 9 = max compression)
                $imagick->setImageCompressionQuality($quality);
                $success = $imagick->writeImage($filename);
                break;

            case 'webp':
                $quality = ($psWebpQuality === false ? 80 : $psWebpQuality);
                $imagick->setImageFormat('webp');
                $imagick->setImageCompressionQuality($quality);
                $success = $imagick->writeImage($filename);
                break;

            case 'avif':
                $quality = ($psAvifQuality === false ? 80 : $psAvifQuality);
                $imagick->setImageFormat('avif');
                $imagick->setImageCompressionQuality($quality);
                $success = $imagick->writeImage($filename);
                break;

            case 'jpg':
            case 'jpeg':
            default:
                $quality = ($psJpegQuality === false ? 90 : $psJpegQuality);
                $imagick->setImageFormat('jpeg');
                $imagick->setImageCompressionQuality($quality);
                $imagick->setInterlaceScheme(Imagick::INTERLACE_PLANE); // Progressive JPEG
                $success = $imagick->writeImage($filename);
                break;
        }

        @chmod($filename, 0664);
        return $success;
    }

    /**
     * Create an image with Imagick or fallback to GD
     */
    public static function create($type, $filename)
    {
        if (extension_loaded('imagick')) {
            try {
                $imagick = new Imagick($filename);
                return $imagick;
            } catch (Exception $e) {
                error_log('Imagick create error: ' . $e->getMessage());
            }
        }

        // Fallback to parent GD implementation
        return parent::create($type, $filename);
    }

    /**
     * Generate thumbnail using Imagick
     */
    public static function thumbnail($image, $cacheImage, $size, $imageType = 'jpg', $disableCache = true, $regenerate = false)
    {
        if (!file_exists($image)) {
            return '';
        }

        if ($regenerate && file_exists(_PS_TMP_IMG_DIR_ . $cacheImage)) {
            @unlink(_PS_TMP_IMG_DIR_ . $cacheImage);
        }

        if ($regenerate || !file_exists(_PS_TMP_IMG_DIR_ . $cacheImage)) {
            // Use Imagick if available
            if (extension_loaded('imagick')) {
                try {
                    $imagick = new Imagick($image);
                    $x = $imagick->getImageWidth();
                    $y = $imagick->getImageHeight();
                    $maxX = $size * 3;

                    // Size is already ok
                    if ($y < $size && $x <= $maxX) {
                        copy($image, _PS_TMP_IMG_DIR_ . $cacheImage);
                    } else {
                        $ratioX = $x / ($y / $size);
                        if ($ratioX > $maxX) {
                            $ratioX = $maxX;
                            $size = $y / ($x / $maxX);
                        }

                        $imagick->thumbnailImage($ratioX, $size, true);

                        // Write with appropriate format
                        self::writeImagick($imageType, $imagick, _PS_TMP_IMG_DIR_ . $cacheImage);
                    }

                    $imagick->clear();
                    $imagick->destroy();
                } catch (Exception $e) {
                    error_log('Imagick thumbnail error: ' . $e->getMessage());
                    // Fallback to parent implementation
                    return parent::thumbnail($image, $cacheImage, $size, $imageType, $disableCache, $regenerate);
                }
            } else {
                // Fallback to parent GD implementation
                return parent::thumbnail($image, $cacheImage, $size, $imageType, $disableCache, $regenerate);
            }
        }

         // Return HTML img tag like parent implementation
        $cacheParam = $disableCache ? '?time=' . time() : '';
        $controller = Context::getContext()->controller;

        if (isset($controller->controller_type) && $controller->controller_type == 'admin') {
            $imagePath = __PS_BASE_URI__ . 'img/tmp/' . $cacheImage . $cacheParam;
        } else {
            $imagePath = _PS_TMP_IMG_ . $cacheImage . $cacheParam;
        }

        return '<img src="' . $imagePath . '" alt="" class="imgm img-thumbnail" />';
    }
}
