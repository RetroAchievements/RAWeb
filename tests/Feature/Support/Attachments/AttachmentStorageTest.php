<?php

declare(strict_types=1);

use App\Support\Attachments\AttachmentStorage;
use App\Support\Csp\ContentSecurityPolicy;
use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;

beforeEach(function () {
    config([
        'filesystems.disks.attachments.key' => 'test-key',
        'filesystems.disks.attachments.secret' => 'test-secret',
        'filesystems.disks.attachments.bucket' => 'attachments',
        'filesystems.disks.attachments.endpoint' => 'http://minio:9000',
        'filesystems.disks.attachments.presign_endpoint' => 'http://localhost:64040',
    ]);
});

it('correctly signs upload URLs according to the content security policy', function () {
    // ARRANGE
    $policy = new ContentSecurityPolicy();
    $policy->configure();

    // ACT
    $url = app(AttachmentStorage::class)->signUploadUrl('pending/501');

    // ASSERT
    expect($url)->toStartWith('http://localhost:64040/attachments/pending/501?');
    expect($policy->getContents())->toContain('http://localhost:64040');
});

it('correctly signs download URLs regardless of their name', function (string $fileName, string $expectedDisposition) {
    // ACT
    $url = app(AttachmentStorage::class)->signDownloadUrl('attachments/01KB4Z7Q3X9V2N8M5R6T1Y0W4E', $fileName);

    // ASSERT
    parse_str(parse_url($url, PHP_URL_QUERY), $query);
    expect($url)->toStartWith('http://localhost:64040/attachments/');
    expect($query['response-content-disposition'])->toEqual($expectedDisposition);
})->with([
    'plain name' => ['Pokemon Red.srm', 'attachment; filename="Pokemon Red.srm"'],
    'non-ASCII name' => [
        'ポケモン 赤.state1',
        "attachment; filename=\"____ _.state1\"; filename*=utf-8''%E3%83%9D%E3%82%B1%E3%83%A2%E3%83%B3%20%E8%B5%A4.state1",
    ],
]);

it('given a checked pending upload, copies it only if unchanged and forces a download on the copy', function () {
    // ARRANGE
    $mockHandler = new MockHandler([new Result()]);
    $storage = new class($mockHandler) extends AttachmentStorage {
        public function __construct(private MockHandler $mockHandler)
        {
        }

        protected function makeClient(string $endpoint): S3Client
        {
            $client = parent::makeClient($endpoint);
            $client->getHandlerList()->setHandler($this->mockHandler);

            return $client;
        }
    };

    // ACT
    $storage->copyPendingToFinal('pending/501', 'attachments/01KB4Z7Q3X9V2N8M5R6T1Y0W4E', '"etag-501"', 'Pokemon Red.srm');

    // ASSERT
    $request = $mockHandler->getLastRequest();
    expect($request->getUri()->getPath())->toEqual('/attachments/attachments/01KB4Z7Q3X9V2N8M5R6T1Y0W4E');
    expect($request->getHeaderLine('x-amz-copy-source'))->toEqual('attachments/pending/501');
    expect($request->getHeaderLine('x-amz-copy-source-if-match'))->toEqual('"etag-501"');
    expect($request->getHeaderLine('x-amz-metadata-directive'))->toEqual('REPLACE');
    expect($request->getHeaderLine('Content-Type'))->toEqual('application/octet-stream');
    expect($request->getHeaderLine('Content-Disposition'))->toEqual('attachment; filename="Pokemon Red.srm"');
});
