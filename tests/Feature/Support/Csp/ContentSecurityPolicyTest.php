<?php

declare(strict_types=1);

use App\Support\Csp\ContentSecurityPolicy;

it('given the attachments bucket is configured, allows connecting to the origin of the signing endpoint', function () {
    // ARRANGE
    config([
        'filesystems.disks.attachments.bucket' => 'attachments',
        'filesystems.disks.attachments.presign_endpoint' => 'http://localhost:64040/some/path',
    ]);
    $policy = new ContentSecurityPolicy();

    // ACT
    $policy->configure();

    // ASSERT
    expect($policy->getContents())->toContain('http://localhost:64040');
    expect($policy->getContents())->not->toContain('/some/path');
});

it('given the attachments bucket is not configured, does not allow connecting to the signing endpoint', function () {
    // ARRANGE
    config([
        'filesystems.disks.attachments.bucket' => null,
        'filesystems.disks.attachments.presign_endpoint' => 'http://localhost:64040',
    ]);
    $policy = new ContentSecurityPolicy();

    // ACT
    $policy->configure();

    // ASSERT
    expect($policy->getContents())->not->toContain('http://localhost:64040');
});
