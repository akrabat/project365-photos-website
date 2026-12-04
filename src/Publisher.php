<?php declare(strict_types=1);

namespace Project365;

use DirectoryIterator;
use RuntimeException;

final class Publisher
{
    public function __construct(private readonly string $outputDir)
    {
        if (!is_dir($outputDir) || !is_writable($outputDir)) {
            throw new RuntimeException("Output directory $outputDir is not a writable directory");
        }
    }

    public function hasFile(string $filename): bool
    {
        return is_file($this->outputDir . '/' . $filename);
    }

    /**
     * Write via a temporary dot-file and rename, so the web server never serves a partial file.
     */
    public function writeFile(string $filename, string $contents): void
    {
        $path = $this->outputDir . '/' . $filename;
        $tempPath = $this->outputDir . '/.' . $filename . '.' . getmypid() . '.tmp';

        if (file_put_contents($tempPath, $contents) === false) {
            if (is_file($tempPath)) {
                unlink($tempPath);
            }
            throw new RuntimeException("Failed to write $tempPath");
        }
        chmod($tempPath, 0644);

        if (!rename($tempPath, $path)) {
            unlink($tempPath);
            throw new RuntimeException("Failed to rename $tempPath to $path");
        }
    }

    public function copyFilesFromDirectory(string $dir): void
    {
        foreach (new DirectoryIterator($dir) as $file) {
            if (!$file->isFile() || str_starts_with($file->getFilename(), '.')) {
                continue;
            }

            $contents = file_get_contents($file->getPathname());
            if ($contents === false) {
                throw new RuntimeException("Failed to read {$file->getPathname()}");
            }
            $this->writeFile($file->getFilename(), $contents);
        }
    }
}
