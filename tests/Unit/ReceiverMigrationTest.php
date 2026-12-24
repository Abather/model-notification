<?php

use Abather\ModelNotification\Tests\TestCase;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(TestCase::class);

function receiverMigration(): object
{
    return require __DIR__.'/../../database/migrations/add_receiver_to_notification_templates_table.php.stub';
}

function insertLegacyTemplate(string $channel = 'sms'): void
{
    DB::table('notification_templates')->insert([
        'model' => 'App\Models\Invoice',
        'key' => 'paid',
        'lang' => 'en',
        'channel' => $channel,
        'template' => 'text',
    ]);
}

beforeEach(fn () => receiverMigration()->down());

afterEach(function () {
    // Leave the table migrated, so the normal rollback still works.
    if (! Schema::hasColumn('notification_templates', 'receiver')) {
        DB::table('notification_templates')->delete();
        receiverMigration()->up();
    }
});

it('gives existing templates the default receiver', function () {
    insertLegacyTemplate();

    receiverMigration()->up();

    expect(DB::table('notification_templates')->value('receiver'))->toBe('App\Models\User')
        ->and(fn () => insertLegacyTemplate())->toThrow(QueryException::class);
});

it('stops on duplicates without touching the table', function () {
    insertLegacyTemplate();
    insertLegacyTemplate();

    expect(fn () => receiverMigration()->up())->toThrow(RuntimeException::class, 'paid')
        ->and(Schema::hasColumn('notification_templates', 'receiver'))->toBeFalse()
        ->and(DB::table('notification_templates')->count())->toBe(2);
});

it('replaces the old unique index', function () {
    Schema::table('notification_templates', function (Blueprint $table) {
        $table->unique(['model', 'lang', 'key', 'channel'], 'templates_unique_keys');
    });

    receiverMigration()->up();
    insertLegacyTemplate();
    DB::table('notification_templates')->insert([
        'model' => 'App\Models\Invoice',
        'receiver' => 'App\Models\Client',
        'key' => 'paid',
        'lang' => 'en',
        'channel' => 'sms',
        'template' => 'text',
    ]);

    expect(DB::table('notification_templates')->count())->toBe(2);
});

it('can be rolled back', function () {
    receiverMigration()->up();
    insertLegacyTemplate();
    receiverMigration()->down();

    expect(Schema::hasColumn('notification_templates', 'receiver'))->toBeFalse()
        ->and(DB::table('notification_templates')->count())->toBe(1);
});
