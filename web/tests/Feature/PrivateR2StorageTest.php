<?php

namespace Tests\Feature;

use Aws\MockHandler;
use Aws\Result;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Filesystem\AwsS3V3Adapter;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateR2StorageTest extends TestCase
{
    public function test_private_r2_operations_use_the_configured_endpoint_and_uploads_omit_acl_headers(): void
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
        $handler = new MockHandler([
            new Result,
            new Result(['UploadId' => 'synthetic-upload']),
            new Result,
            new Result(['ContentLength' => strlen('synthetic PDF')]),
            new Result(['Body' => Utils::streamFor('synthetic PDF')]),
            new Result,
        ]);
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

        $this->assertTrue($disk->fileExists('project-approvals/example.pdf'));
        $this->assertSame(strlen('synthetic PDF'), $disk->size('project-approvals/example.pdf'));

        $this->assertSame('synthetic PDF', $disk->get('project-approvals/example.pdf'));
        $this->assertSame('GET', $handler->getLastRequest()->getMethod());
        $this->assertSame($endpoint.'/assocmap-media-test/project-approvals/example.pdf', (string) $handler->getLastRequest()->getUri());

        $this->assertTrue($disk->delete('project-approvals/example.pdf'));
        $this->assertSame('DELETE', $handler->getLastRequest()->getMethod());
        $this->assertSame($endpoint.'/assocmap-media-test/project-approvals/example.pdf', (string) $handler->getLastRequest()->getUri());
    }
}
