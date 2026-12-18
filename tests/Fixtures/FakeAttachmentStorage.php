<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Support\Attachments\AttachmentStorage;
use Closure;
use RuntimeException;

/**
 * An in-memory stand-in for the attachments bucket.
 * Storage::fake() can't fake raw S3 client calls. Swap this
 * class in with `$this->app->instance(AttachmentStorage::class, $fake)`.
 */
class FakeAttachmentStorage extends AttachmentStorage
{
    /** @var array<string, array{sizeBytes: int, etag: string, fileName: ?string}> */
    public array $objects = [];

    /**
     * Simulates work happening while a copy is in progress.
     */
    public ?Closure $duringCopy = null;

    /**
     * Simulates a browser upload to a signed URL.
     */
    public function putObject(string $key, int $sizeBytes, ?string $contents = null): void
    {
        $this->objects[$key] = [
            'sizeBytes' => $sizeBytes,
            'etag' => '"' . md5($contents ?? ($key . $sizeBytes)) . '"',
            'fileName' => null,
        ];
    }

    public function has(string $key): bool
    {
        return isset($this->objects[$key]);
    }

    public function signUploadUrl(string $key): string
    {
        return 'https://attachments.test/upload/' . $key;
    }

    public function head(string $key): ?array
    {
        if (!$this->has($key)) {
            return null;
        }

        return [
            'sizeBytes' => $this->objects[$key]['sizeBytes'],
            'etag' => $this->objects[$key]['etag'],
        ];
    }

    public function copyPendingToFinal(string $pendingKey, string $finalKey, string $etag, string $fileName): void
    {
        if (!$this->has($pendingKey) || $this->objects[$pendingKey]['etag'] !== $etag) {
            throw new RuntimeException("Precondition failed copying {$pendingKey}.");
        }

        if ($this->duringCopy) {
            ($this->duringCopy)();
        }

        $this->objects[$finalKey] = [...$this->objects[$pendingKey], 'fileName' => $fileName];
    }

    public function delete(string $key): void
    {
        unset($this->objects[$key]);
    }

    public function signDownloadUrl(string $key, string $fileName): string
    {
        return 'https://attachments.test/download/' . $key . '?filename=' . rawurlencode($fileName);
    }
}
