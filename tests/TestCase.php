<?php

declare(strict_types=1);

namespace Droath\Vocalize\Tests;

use Droath\Vocalize\VocalizeServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Illuminate\Database\Eloquent\Factories\Factory;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Droath\\Vocalize\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');

        // Use array cache driver to avoid database cache table requirement
        config()->set('cache.default', 'array');

        // Set default vocalize provider for testing
        config()->set('vocalize.default', 'deepgram');

        /*
         foreach (\Illuminate\Support\Facades\File::allFiles(__DIR__ . '/../database/migrations') as $migration) {
            (include $migration->getRealPath())->up();
         }
         */
    }

    protected function getPackageProviders($app)
    {
        return [
            VocalizeServiceProvider::class,
        ];
    }
}
