<?php

use Abather\ModelNotification\Models\NotificationTemplate;
use Abather\ModelNotification\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use Workbench\App\Models\Invoice;

uses(TestCase::class);

beforeEach(function () {
    NotificationTemplate::query()->delete();
});

function makeFileTemplate(string $text, string $key = 'file_key'): void
{
    Invoice::makeTemplateMessage()
        ->key($key)
        ->channel('email')
        ->lang('en')
        ->template($text)
        ->includeFile()
        ->save();
}

it('resolves file_path and other file variables to the file URL', function () {
    makeFileTemplate('Download: [file_path] | [file] | [attachment]');

    Storage::disk('local')->put('invoices/123.pdf', 'fake pdf content');

    $invoice = Invoice::forceCreate([
        'amount' => 100,
        'file' => 'invoices/123.pdf',
    ]);

    $url = Storage::url('invoices/123.pdf');

    expect($invoice->getTemplateMessageText('file_key', 'en', 'email'))
        ->toBe("Download: {$url} | {$url} | {$url}");
});

it('returns the actual file URL from getFile', function () {
    makeFileTemplate('Download: [file_path]');

    $invoice = Invoice::forceCreate([
        'amount' => 100,
        'file' => 'invoices/123.pdf',
    ]);

    expect($invoice->getFile('file_key', 'en', 'email'))
        ->toContain('invoices/123.pdf');
});

it('returns an empty string when the model has no file', function () {
    makeFileTemplate('Download: [file_path]');

    $invoice = Invoice::forceCreate([
        'amount' => 100,
        'file' => null,
    ]);

    expect($invoice->getTemplateMessageText('file_key', 'en', 'email'))->toBe('Download: ');
});

it('respects preventIncludingFile for file variables', function () {
    config([
        'model-notification.prevent_including_file' => true,
        'model-notification.variables.fallback_value' => 'N/A',
    ]);

    makeFileTemplate('Download: [file_path]');

    $invoice = Invoice::forceCreate([
        'amount' => 100,
        'file' => 'invoices/123.pdf',
    ]);

    expect($invoice->getTemplateMessageText('file_key', 'en', 'email'))->toBe('Download: N/A');
});

it('uses the static file_name attribute override', function () {
    $model = new class extends \Illuminate\Database\Eloquent\Model implements \Abather\ModelNotification\Contracts\Notifier {
        use \Abather\ModelNotification\Notifier;

        public static $file_name = 'attachment';

        protected $table = 'invoices';
        protected $fillable = ['attachment'];

        public function getTable() { return 'invoices'; }
    };

    expect($model::isFileVariable('file_path'))->toBeTrue();
    expect($model->getFileName())->toBe('attachment');
});
