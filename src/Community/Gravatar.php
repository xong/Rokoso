<?php

declare(strict_types=1);

namespace App\Community;

use App\Service\ImageUploader;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Takes over the Gravatar picture of an address once, on request of its owner, and stores it like an upload.
 * Visitors never load anything from Gravatar, and nobody's address is sent there without asking
 * (Gravatar only gets the SHA-256 of the address, from the server).
 */
final readonly class Gravatar
{
    private const string URL = 'https://gravatar.com/avatar/%s?s=256&d=404';
    private const int MAX_BYTES = 2 * 1024 * 1024;
    private const array TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function __construct(
        private HttpClientInterface $client,
        private ImageUploader $images,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @return string|null path of the stored picture; null = no picture at Gravatar or Gravatar not reachable
     */
    public function import(string $email, string $folder, ?string $replaces = null): ?string
    {
        $hash = hash('sha256', mb_strtolower(trim($email)));
        try {
            $response = $this->client->request('GET', \sprintf(self::URL, $hash), ['timeout' => 5, 'max_redirects' => 2]);
            if (200 !== $response->getStatusCode()) {
                return null;
            }
            $type = strtolower(trim(explode(';', $response->getHeaders()['content-type'][0] ?? '')[0]));
            $content = $response->getContent();
        } catch (ExceptionInterface $e) {
            $this->logger->error('Gravatar not reachable: {message}', ['message' => $e->getMessage()]);

            return null;
        }
        if (!isset(self::TYPES[$type]) || '' === $content || \strlen($content) > self::MAX_BYTES || false === @getimagesizefromstring($content)) {
            return null;
        }

        return $this->images->storeContent($content, self::TYPES[$type], $folder, $replaces);
    }
}
