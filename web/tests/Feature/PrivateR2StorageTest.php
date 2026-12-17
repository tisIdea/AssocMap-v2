<?php

namespace Tests\Feature;

use Aws\MockHandler;
use Aws\Result;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateR2StorageTest extends TestCase
{
    public function test_r2_upload_requests_use_the_configured_endpoint_without_acl_headers(): void
    {
        $endpoint = 'https://'.str_repeat('a', 32).'.r2.cloudflarestorage.com';
        config(['filesystems.disks.r2' => [
            'driver' => 'r2',
            'key' => 'synthetic-key',
            'secret' => 'synthetic-secret',
            'bucket' => 'assocmap-media-test',
            'endpoint' => $endpoint,
            'region' => 'auto',
            'use_path_style_endpoint' => true,
            'request_checksum_calculation' => 'when_required',
        ]]);

        $disk = Storage::disk('r2');
        $this->assertInstanceOf(AwsS3V3Adapter::class, $disk);
        $client = $disk->getClient();
        $handler = new MockHandler([new Result, new Result(['UploadId' => 'synthetic-upload'])]);
        $client->getHandlerList()->setHandler($handler);

        $this->assertTrue($disk->put('project-approvals/example.pdf', 'synthetic PDF', 'private'));
        $request = $handler->getLastRequest();
        $this->assertSame($endpoint.'/assocmap-media-test/project-approvals/example.pdf', (string) $request->getUri());
        $this->assertFalse($request->hasHeader('x-amz-acl'));
        $this->assertFalse($request->hasHeader('x-amz-checksum-crc32'));

        $client->createMultipartUpload([
            'Bucket' => 'assocmap-media-test',
            'Key' => 'project-approvals/example.pdf',
            'ACL' => 'private',
        ]);

        $this->assertFalse($handler->getLastRequest()->hasHeader('x-amz-acl'));
    }
}
