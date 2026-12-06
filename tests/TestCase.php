<?php

namespace SextaNet\LaravelOneclick\Tests;

use Illuminate\Database\Eloquent\Factories\Factory;
use Orchestra\Testbench\TestCase as Orchestra;
use SextaNet\LaravelOneclick\LaravelOneclickServiceProvider;
use SextaNet\TransbankSandbox\TransbankSandboxServiceProvider;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'SextaNet\\LaravelOneclick\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        return [
            LaravelOneclickServiceProvider::class,
            TransbankSandboxServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');
        config()->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));

        /*
        $migration = include __DIR__.'/../database/migrations/create_laravel-oneclick_table.php.stub';
        $migration->up();
        */
    }
}
