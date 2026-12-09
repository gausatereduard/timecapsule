<?php

namespace Tests\Unit;

use App\Services\UploadLimit;
use Aws\Result;
use Aws\Ssm\SsmClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

class UploadLimitTest extends TestCase
{
    public function test_cached_limit_expires_and_failure_recovers_without_using_the_local_default(): void
    {
        $name = '/test/'.Str::uuid().'/upload-limit';
        config(['timecapsule.upload_limit_parameter' => $name]);
        $ssm = $this->mock(SsmClient::class);
        $ssm->shouldReceive('getParameter')->with(['Name' => $name])->once()->ordered()
            ->andReturn(new Result(['Parameter' => ['Type' => 'String', 'Value' => '5']]));
        $ssm->shouldReceive('getParameter')->with(['Name' => $name])->once()->ordered()
            ->andThrow(new RuntimeException('raw service response'));
        $ssm->shouldReceive('getParameter')->with(['Name' => $name])->once()->ordered()
            ->andReturn(new Result(['Parameter' => ['Type' => 'String', 'Value' => '1']]));
        Log::shouldReceive('warning')->once()->with('Attachment limit unavailable.', ['exception' => RuntimeException::class]);

        try {
            $this->freezeTime();
            $this->assertSame(5, (new UploadLimit)->megabytes());
            $this->travel(29)->seconds();
            Cache::forgetDriver('file'); // Another reader with a fresh cache store instance.
            $this->assertSame(5, (new UploadLimit)->megabytes());
            $this->travel(1)->seconds();
            $this->assertNull((new UploadLimit)->megabytes());
            $this->assertSame(1, (new UploadLimit)->megabytes());
        } finally {
            Cache::store('file')->forget('timecapsule:upload-limit:'.config('timecapsule.aws_region').':'.$name);
        }
    }

    public function test_remote_value_must_be_a_string_parameter_containing_one_digit_from_one_to_five(): void
    {
        $name = '/test/'.Str::uuid();
        config(['timecapsule.upload_limit_parameter' => $name]);
        $ssm = $this->mock(SsmClient::class);
        foreach (['0', '6', '2.0', ' 2', '02', '', null] as $value) {
            $ssm->shouldReceive('getParameter')->once()->ordered()->andReturn(new Result([
                'Parameter' => ['Type' => 'String', 'Value' => $value],
            ]));
            $this->assertNull((new UploadLimit)->megabytes());
        }
        $ssm->shouldReceive('getParameter')->once()->andReturn(new Result([
            'Parameter' => ['Type' => 'StringList', 'Value' => '2'],
        ]));
        $this->assertNull((new UploadLimit)->megabytes());
    }
}
