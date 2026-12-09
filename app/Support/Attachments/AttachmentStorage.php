<?php

declare(strict_types=1);

namespace App\Support\Attachments;

use Aws\CommandInterface;
use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;

/**
 * Every call to the private attachments bucket goes through this class.
 * Browsers move the bytes with signed URLs.
 *
 * Signed URLs are bearer credentials. They should never be logged.
 */
class AttachmentStorage
{
    private ?S3Client $serverClient = null;
    private ?S3Client $signingClient = null;

    /**
     * Pending objects are named by the pending attachment's id.
     * Storage deletes anything left under this prefix after one day.
     */
    public function pendingKey(int $pendingAttachmentId): string
    {
        return 'pending/' . $pendingAttachmentId;
    }

    /**
     * Each call must return a unique key.
     */
    public function newFinalKey(): string
    {
        return 'attachments/' . Str::ulid();
    }

    /**
     * A signed PUT only covers the host. It cannot limit the
     * size or type of what is uploaded. Check the object with head().
     */
    public function signUploadUrl(string $key): string
    {
        $command = $this->signingClient()->getCommand('PutObject', [
            'Bucket' => $this->bucket(),
            'Key' => $key,
        ]);

        return $this->presign($command, (int) config('attachments.upload_url_lifetime_minutes'));
    }

    /**
     * @return array{sizeBytes: int, etag: string}|null null when no object exists at the given key
     */
    public function head(string $key): ?array
    {
        try {
            $result = $this->serverClient()->headObject([
                'Bucket' => $this->bucket(),
                'Key' => $key,
            ]);
        } catch (S3Exception $e) {
            if ($e->getStatusCode() === 404) {
                return null;
            }

            throw $e;
        }

        return [
            'sizeBytes' => (int) $result['ContentLength'],
            'etag' => (string) $result['ETag'],
        ];
    }

    /**
     * Copies an uploaded object to its final key and stores headers that force
     * a download. The copy fails if the object changed since it was checked.
     * Storage::copy() is not used because it sends an ACL header which R2 rejects.
     */
    public function copyPendingToFinal(string $pendingKey, string $finalKey, string $etag, string $fileName): void
    {
        $this->serverClient()->copyObject([
            'Bucket' => $this->bucket(),
            'Key' => $finalKey,
            'CopySource' => $this->copySource($pendingKey),
            'CopySourceIfMatch' => $etag,
            'MetadataDirective' => 'REPLACE',
            'ContentType' => 'application/octet-stream',
            'ContentDisposition' => $this->attachmentDisposition($fileName),
        ]);
    }

    public function delete(string $key): void
    {
        $this->serverClient()->deleteObject([
            'Bucket' => $this->bucket(),
            'Key' => $key,
        ]);
    }

    public function signDownloadUrl(string $key, string $fileName): string
    {
        $command = $this->signingClient()->getCommand('GetObject', [
            'Bucket' => $this->bucket(),
            'Key' => $key,
            'ResponseContentDisposition' => $this->attachmentDisposition($fileName),
            'ResponseContentType' => 'application/octet-stream',
            'ResponseCacheControl' => 'private, no-store',
        ]);

        return $this->presign($command, (int) config('attachments.download_url_lifetime_minutes'));
    }

    private function presign(CommandInterface $command, int $lifetimeMinutes): string
    {
        return (string) $this->signingClient()
            ->createPresignedRequest($command, "+{$lifetimeMinutes} minutes")
            ->getUri();
    }

    private function attachmentDisposition(string $fileName): string
    {
        $fileName = str_replace(['/', '\\'], '_', $fileName);
        $asciiFallback = (string) preg_replace('/[^\x20-\x7e]|%/u', '_', $fileName);

        return HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $fileName, $asciiFallback);
    }

    private function copySource(string $key): string
    {
        return $this->bucket() . '/' . implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    private function bucket(): string
    {
        return (string) config('filesystems.disks.attachments.bucket');
    }

    /**
     * Heads, copies, and deletes from the app server.
     */
    private function serverClient(): S3Client
    {
        return $this->serverClient ??= $this->makeClient((string) config('filesystems.disks.attachments.endpoint'));
    }

    /**
     * Signs URLs against the endpoint the browser can reach.
     * Rewriting the host of a URL after signing would break its signature.
     */
    private function signingClient(): S3Client
    {
        return $this->signingClient ??= $this->makeClient((string) config('filesystems.disks.attachments.presign_endpoint'));
    }

    protected function makeClient(string $endpoint): S3Client
    {
        $disk = config('filesystems.disks.attachments');

        return new S3Client([
            'version' => 'latest',
            'region' => $disk['region'],
            'endpoint' => $endpoint,
            'use_path_style_endpoint' => $disk['use_path_style_endpoint'],
            'credentials' => [
                'key' => (string) $disk['key'],
                'secret' => (string) $disk['secret'],
            ],
        ]);
    }
}
