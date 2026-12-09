<?php

namespace App\Services;

use Aws\Ssm\SsmClient;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

class UploadLimit
{
    /** Null means the configured remote limit is unavailable: reject new attachments. */
    public function megabytes(): ?int
    {
        $name = config('timecapsule.upload_limit_parameter');
        if ($name === null || $name === '') {
            return config('timecapsule.max_upload_mb');
        }

        $key = 'timecapsule:upload-limit:'.config('timecapsule.aws_region').':'.$name;
        try {
            return Cache::store('file')->remember($key, 30, function () use ($name): int {
                $result = app(SsmClient::class)->getParameter(['Name' => $name]);
                $parameter = $result['Parameter'];
                $value = $parameter['Value'] ?? null;
                if (($parameter['Type'] ?? null) !== 'String' || ! in_array($value, ['1', '2', '3', '4', '5'], true)) {
                    throw new UnexpectedValueException('Invalid upload limit.');
                }

                return (int) $value;
            });
        } catch (Exception $e) {
            // SDK exception messages can include raw requests and service responses.
            Log::warning('Attachment limit unavailable.', ['exception' => $e::class]);

            return null;
        }
    }
}
