<?php

namespace Abather\ModelNotification\Tests;

use Abather\ModelNotification\ModelNotificationServiceProvider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Abather\\ModelNotification\\Database\\Factories\\'.class_basename($modelName).'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        return [
            ModelNotificationServiceProvider::class,
        ];
    }

    protected function getEnvironmentSetUp($app)
    {
        config()->set('database.default', env('DB_CONNECTION', 'testing'));
        config()->set('filesystems.default', 'local');
        config()->set('filesystems.disks.local.root', storage_path('framework/testing/disks/local'));
    }

    protected function defineDatabaseMigrations()
    {
        // The published create stub has no down(), so a persistent database keeps the table between tests.
        Schema::dropIfExists('notification_templates');

        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadMigrationsFrom(__DIR__.'/../workbench/database/migrations');
    }
}
