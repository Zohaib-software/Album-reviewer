<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class ImageUploadService
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    private const ALLOWED_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp'];

    private const MAX_FILE_SIZE = 10 * 1024 * 1024; // 10MB

    private const DEFAULT_MAX_WIDTH = 2048;
    private const DEFAULT_MAX_HEIGHT = 2048;

    private const JPEG_QUALITY = 85;
    private const PNG_COMPRESSION = 6;
    private const WEBP_QUALITY = 85;

    private string $projectDir;

    public function __construct(string $kernelProjectDir)
    {
        $this->projectDir = $kernelProjectDir;
    }

    public function upload(
        ?UploadedFile $file,
        string $uploadDir = 'images',
        ?int $maxWidth = null,
        ?int $maxHeight = null,
        bool $compress = true,
        ?int $minWidth = null,
        ?int $minHeight = null,
    ): ?string {
        if (!$file instanceof UploadedFile) {
            return null;
        }

        $this->validateFile($file);

        $extension = $this->getSecureExtension($file);
        $filename = $this->generateUniqueFilename($file->getClientOriginalName(), $extension);
        $fullUploadPath = $this->projectDir.'/public/'.$uploadDir;

        $this->ensureDirectoryExists($fullUploadPath);

        $targetPath = $fullUploadPath.'/'.$filename;

        $this->processAndSaveImageFromPath(
            $file->getPathname(),
            $targetPath,
            $maxWidth ?? self::DEFAULT_MAX_WIDTH,
            $maxHeight ?? self::DEFAULT_MAX_HEIGHT,
            $minWidth,
            $minHeight,
            $compress
        );

        return $uploadDir.'/'.$filename;
    }

    /**
     * Import an image already on disk (e.g. after downloading remote cover art) into public uploads.
     *
     * @return non-empty-string|null Relative path under public/ (e.g. images/covers/cover_xxx.jpg)
     */
    public function importFromFilesystemPath(string $absolutePath, string $uploadDir = 'images/covers'): ?string
    {
        if (!is_file($absolutePath) || !is_readable($absolutePath)) {
            return null;
        }

        $imageInfo = @getimagesize($absolutePath);
        if (false === $imageInfo) {
            return null;
        }

        $imageType = $imageInfo[2];
        $extension = match ($imageType) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };
        if (null === $extension) {
            return null;
        }

        $filename = 'cover_'.uniqid('', true).'.'.$extension;
        $fullUploadPath = $this->projectDir.'/public/'.$uploadDir;
        $this->ensureDirectoryExists($fullUploadPath);
        $targetPath = $fullUploadPath.'/'.$filename;

        try {
            $this->processAndSaveImageFromPath(
                $absolutePath,
                $targetPath,
                self::DEFAULT_MAX_WIDTH,
                self::DEFAULT_MAX_HEIGHT,
                null,
                null,
                true
            );
        } catch (FileException) {
            return null;
        }

        return $uploadDir.'/'.$filename;
    }

    /**
     * Import into a fixed path under public/. If the file already exists and is non-empty, returns that path without reprocessing.
     *
     * @param string $relativePathUnderPublic e.g. images/covers/mb_{uuid}.jpg
     *
     * @return non-empty-string|null Relative path under public/
     */
    public function importFromFilesystemPathToNamedFile(string $absoluteSourcePath, string $relativePathUnderPublic): ?string
    {
        $relativePathUnderPublic = ltrim(str_replace('\\', '/', $relativePathUnderPublic), '/');
        if ('' === $relativePathUnderPublic || str_contains($relativePathUnderPublic, '..')) {
            return null;
        }

        $fullTarget = $this->projectDir.'/public/'.$relativePathUnderPublic;
        if (is_file($fullTarget) && filesize($fullTarget) > 0) {
            return $relativePathUnderPublic;
        }

        if (!is_file($absoluteSourcePath) || !is_readable($absoluteSourcePath)) {
            return null;
        }

        $imageInfo = @getimagesize($absoluteSourcePath);
        if (false === $imageInfo) {
            return null;
        }

        $targetExtension = strtolower((string) pathinfo($fullTarget, PATHINFO_EXTENSION));
        if (!\in_array($targetExtension, self::ALLOWED_EXTENSIONS, true)) {
            return null;
        }

        $dir = \dirname($fullTarget);
        $this->ensureDirectoryExists($dir);

        try {
            $this->processAndSaveImageFromPath(
                $absoluteSourcePath,
                $fullTarget,
                self::DEFAULT_MAX_WIDTH,
                self::DEFAULT_MAX_HEIGHT,
                null,
                null,
                true
            );
        } catch (FileException) {
            return null;
        }

        return $relativePathUnderPublic;
    }

    /**
     * Whether public/{relativePath} exists and is a non-empty file.
     */
    public function publicFileExists(string $relativePathUnderPublic): bool
    {
        $relativePathUnderPublic = ltrim(str_replace('\\', '/', $relativePathUnderPublic), '/');
        if ('' === $relativePathUnderPublic || str_contains($relativePathUnderPublic, '..')) {
            return false;
        }
        $full = $this->projectDir.'/public/'.$relativePathUnderPublic;

        return is_file($full) && filesize($full) > 0;
    }

    private function validateFile(UploadedFile $file): void
    {
        if (!$file->isValid()) {
            throw new FileException('Invalid file upload.');
        }

        if ($file->getSize() > self::MAX_FILE_SIZE) {
            throw new FileException(sprintf('File size exceeds maximum allowed size of %dMB.', self::MAX_FILE_SIZE / 1024 / 1024));
        }

        $imageInfo = @getimagesize($file->getPathname());
        if (false === $imageInfo) {
            throw new FileException('File is not a valid image or could not be read.');
        }

        $detectedMimeType = $imageInfo['mime'] ?? null;
        if (!$detectedMimeType || !in_array($detectedMimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new FileException(sprintf('Invalid image type: %s. Allowed types: %s', $detectedMimeType ?? 'unknown', implode(', ', self::ALLOWED_MIME_TYPES)));
        }

        $mimeType = $file->getMimeType();
        if (!in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new FileException(sprintf('Invalid MIME type: %s. Allowed types: %s', $mimeType, implode(', ', self::ALLOWED_MIME_TYPES)));
        }

        if ($mimeType !== $detectedMimeType) {
            throw new FileException('File MIME type does not match actual image content.');
        }
    }

    private function getSecureExtension(UploadedFile $file): string
    {
        $extension = strtolower($file->guessExtension() ?? '');

        if (!in_array($extension, self::ALLOWED_EXTENSIONS, true)) {
            $mimeType = $file->getMimeType();
            $extension = match ($mimeType) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
                default => throw new FileException('Unable to determine file extension.'),
            };
        }

        return $extension;
    }

    private function generateUniqueFilename(string $originalName, string $extension): string
    {
        $nameWithoutExtension = pathinfo($originalName, PATHINFO_FILENAME);
        $sanitized = preg_replace('/[^a-z0-9\-_]/i', '', $nameWithoutExtension);
        $sanitized = substr($sanitized, 0, 50);

        if (empty($sanitized)) {
            $sanitized = 'image';
        }

        return $sanitized.'_'.uniqid('', true).'.'.$extension;
    }

    private function ensureDirectoryExists(string $directory): void
    {
        if (!is_dir($directory)) {
            if (!mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new FileException(sprintf('Unable to create directory: %s', $directory));
            }
        }
    }

    private function processAndSaveImageFromPath(
        string $sourcePath,
        string $targetPath,
        int $maxWidth,
        int $maxHeight,
        ?int $minWidth,
        ?int $minHeight,
        bool $compress,
    ): void {
        if (!extension_loaded('gd')) {
            throw new FileException('GD extension is not available.');
        }

        $imageInfo = @getimagesize($sourcePath);
        if (false === $imageInfo) {
            throw new FileException('Unable to read image file.');
        }

        [$originalWidth, $originalHeight, $imageType] = $imageInfo;

        if (null !== $minWidth && $originalWidth < $minWidth) {
            throw new FileException(sprintf('Image width must be at least %d pixels.', $minWidth));
        }

        if (null !== $minHeight && $originalHeight < $minHeight) {
            throw new FileException(sprintf('Image height must be at least %d pixels.', $minHeight));
        }

        $sourceImage = $this->createImageResource($sourcePath, $imageType);
        if (false === $sourceImage) {
            throw new FileException('Unable to create image resource.');
        }

        [$newWidth, $newHeight] = $this->calculateDimensions($originalWidth, $originalHeight, $maxWidth, $maxHeight);

        $targetExtension = strtolower(pathinfo($targetPath, PATHINFO_EXTENSION));
        $outputImage = imagecreatetruecolor($newWidth, $newHeight);

        if ('png' === $targetExtension || 'webp' === $targetExtension) {
            imagealphablending($outputImage, false);
            imagesavealpha($outputImage, true);
            $transparent = imagecolorallocatealpha($outputImage, 0, 0, 0, 127);
            imagefill($outputImage, 0, 0, $transparent);
        } else {
            $white = imagecolorallocate($outputImage, 255, 255, 255);
            imagefill($outputImage, 0, 0, $white);
        }

        imagecopyresampled(
            $outputImage,
            $sourceImage,
            0,
            0,
            0,
            0,
            $newWidth,
            $newHeight,
            $originalWidth,
            $originalHeight
        );

        $this->saveImage($outputImage, $targetPath, $targetExtension, $compress);

        imagedestroy($sourceImage);
        imagedestroy($outputImage);
    }

    private function createImageResource(string $pathname, int $imageType)
    {
        return match ($imageType) {
            IMAGETYPE_JPEG => imagecreatefromjpeg($pathname),
            IMAGETYPE_PNG => imagecreatefrompng($pathname),
            IMAGETYPE_WEBP => imagecreatefromwebp($pathname),
            default => false,
        };
    }

    private function calculateDimensions(int $width, int $height, int $maxWidth, int $maxHeight): array
    {
        if ($width <= $maxWidth && $height <= $maxHeight) {
            return [$width, $height];
        }

        $ratio = $width / $height;

        if ($width > $height) {
            $newWidth = min($width, $maxWidth);
            $newHeight = (int) round($newWidth / $ratio);
        } else {
            $newHeight = min($height, $maxHeight);
            $newWidth = (int) round($newHeight * $ratio);
        }

        if ($newWidth > $maxWidth) {
            $newWidth = $maxWidth;
            $newHeight = (int) round($newWidth / $ratio);
        }

        if ($newHeight > $maxHeight) {
            $newHeight = $maxHeight;
            $newWidth = (int) round($newHeight * $ratio);
        }

        return [$newWidth, $newHeight];
    }

    private function saveImage($imageResource, string $targetPath, string $extension, bool $compress): void
    {
        $success = match ($extension) {
            'jpg', 'jpeg' => imagejpeg($imageResource, $targetPath, $compress ? self::JPEG_QUALITY : 100),
            'png' => imagepng($imageResource, $targetPath, $compress ? self::PNG_COMPRESSION : 0),
            'webp' => imagewebp($imageResource, $targetPath, $compress ? self::WEBP_QUALITY : 100),
            default => false,
        };

        if (!$success) {
            throw new FileException('Unable to save image file.');
        }
    }

    public function delete(string $filePath): bool
    {
        if (empty($filePath)) {
            return false;
        }

        $fullPath = $this->projectDir.'/public/'.ltrim($filePath, '/');

        if (!file_exists($fullPath)) {
            return false;
        }

        if (!is_file($fullPath)) {
            return false;
        }

        return unlink($fullPath);
    }
}
