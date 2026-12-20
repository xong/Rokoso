<?php

declare(strict_types=1);

namespace App\Search;

use PrinsFrank\PdfParser\PdfParser;
use Psr\Log\LoggerInterface;

/**
 * Reads the text of a PDF or plain text file for the search. Never call it while a request is answered
 * (crafted PDFs can take long): app:files:index runs it in the background.
 */
final readonly class TextExtractor
{
    /** Larger files are skipped (scans, brochures): their text rarely helps and parsing costs memory. */
    public const int MAX_FILE_SIZE = 15 * 1024 * 1024;

    /** Kept characters per file: enough for minutes, statutes and budget plans. */
    public const int MAX_TEXT_LENGTH = 200_000;

    public const array TEXT_TYPES = ['text/plain', 'text/csv', 'text/markdown', 'text/x-markdown'];

    public function __construct(private LoggerInterface $logger)
    {
    }

    public static function supports(string $mimeType, string $filename): bool
    {
        return self::isPdf($mimeType, $filename) || \in_array($mimeType, self::TEXT_TYPES, true);
    }

    /**
     * @return string|null the normalized text; null when the file cannot be read
     */
    public function extract(string $path, string $mimeType, string $filename): ?string
    {
        $size = @filesize($path);
        if (false === $size || $size > self::MAX_FILE_SIZE) {
            return null;
        }

        try {
            $text = self::isPdf($mimeType, $filename)
                ? new PdfParser()->parseFile($path)->getText()
                : (string) file_get_contents($path, length: self::MAX_TEXT_LENGTH * 4);
        } catch (\Throwable $e) {
            // broken, encrypted with a password or unusual PDFs: the file stays findable by its name
            $this->logger->info('No text from {file}: {message}', ['file' => $filename, 'message' => $e->getMessage()]);

            return null;
        }

        return self::normalize($text);
    }

    public static function normalize(string $text): string
    {
        if (!mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        // control characters and runs of whitespace become single spaces
        $text = (string) preg_replace('/[\p{Cc}\p{Z}]+/u', ' ', $text);

        return trim(mb_substr($text, 0, self::MAX_TEXT_LENGTH));
    }

    private static function isPdf(string $mimeType, string $filename): bool
    {
        return 'application/pdf' === $mimeType || str_ends_with(mb_strtolower($filename), '.pdf');
    }
}
