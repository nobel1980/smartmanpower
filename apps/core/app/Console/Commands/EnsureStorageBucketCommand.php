<?php

namespace App\Console\Commands;

use Aws\S3\Exception\S3Exception;
use Aws\S3\S3Client;
use Illuminate\Console\Command;

final class EnsureStorageBucketCommand extends Command
{
    protected $signature = 'storage:ensure-bucket';

    protected $description = 'Ensure the configured S3/MinIO bucket exists and configure local CORS rules for presigned uploads.';

    public function handle(): int
    {
        $disk = config('filesystems.disks.s3');
        $bucket = (string) ($disk['bucket'] ?? '');
        $endpoint = $disk['endpoint'] ?? null;

        if ($bucket === '') {
            $this->error('AWS_BUCKET is not configured.');

            return self::FAILURE;
        }

        $clientConfig = [
            'version' => 'latest',
            'region' => (string) ($disk['region'] ?? 'us-east-1'),
            'credentials' => [
                'key' => (string) ($disk['key'] ?? ''),
                'secret' => (string) ($disk['secret'] ?? ''),
            ],
            'use_path_style_endpoint' => (bool) ($disk['use_path_style_endpoint'] ?? false),
        ];

        if (is_string($endpoint) && $endpoint !== '') {
            $clientConfig['endpoint'] = $endpoint;
        }

        $client = new S3Client($clientConfig);

        if (! $client->doesBucketExist($bucket)) {
            $client->createBucket(['Bucket' => $bucket]);
            $this->info("Created bucket [{$bucket}].");
        } else {
            $this->info("Bucket [{$bucket}] already exists.");
        }

        try {
            $client->putBucketCors([
                'Bucket' => $bucket,
                'CORSConfiguration' => [
                    'CORSRules' => [
                        [
                            'AllowedHeaders' => ['*'],
                            'AllowedMethods' => ['GET', 'PUT', 'HEAD'],
                            'AllowedOrigins' => [
                                'http://localhost:8088',
                                'http://smartmanpower.test:8088',
                                'http://*.smartmanpower.test:8088',
                            ],
                            'ExposeHeaders' => ['ETag'],
                            'MaxAgeSeconds' => 3000,
                        ],
                    ],
                ],
            ]);
            $this->info("Applied CORS policy to bucket [{$bucket}].");
        } catch (S3Exception $e) {
            $this->warn('CORS configuration skipped: '.$e->getAwsErrorMessage());
        }

        return self::SUCCESS;
    }
}
