<?php

namespace App\Providers;

use Aws\Credentials\CredentialProvider;
use Aws\Ssm\SsmClient;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SsmClient::class, fn () => new SsmClient([
            'version' => '2014-11-06',
            'region' => config('timecapsule.aws_region'),
            'credentials' => CredentialProvider::memoize(CredentialProvider::instanceProfile([
                'timeout' => 1,
                'retries' => 0,
                'ec2_metadata_v1_disabled' => true,
            ])),
            'http' => ['connect_timeout' => 1, 'timeout' => 2],
            'retries' => 0,
        ]));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
