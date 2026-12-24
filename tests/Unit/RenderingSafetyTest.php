<?php

use Abather\ModelNotification\Tests\TestCase;
use Workbench\App\Models\Client;
use Workbench\App\Models\Invoice;

uses(TestCase::class);

function template(string $text): void
{
    Invoice::makeTemplateMessage()->key('safety')->channel('sms')->lang('en')->template($text)->save();
}

it('never runs variables found inside resolved values', function () {
    template('Hello [client->name]');
    $client = Client::create(['name' => '[delete()]']);
    $invoice = Invoice::forceCreate(['client_id' => $client->id, 'amount' => 10]);

    expect($invoice->getTemplateMessageText('safety', 'en', 'sms'))->toBe('Hello [delete()]');
    expect(Invoice::count())->toBe(1);
});

it('never calls Eloquent methods from a template', function () {
    template('[delete()]');
    $invoice = Invoice::forceCreate(['amount' => 10]);

    expect($invoice->getTemplateMessageText('safety', 'en', 'sms'))->toBe('');
    expect(Invoice::count())->toBe(1);
});

it('sees a template edited after it was loaded', function () {
    template('old');
    $invoice = Invoice::forceCreate(['amount' => 10]);
    $invoice->getTemplateMessageText('safety', 'en', 'sms');

    Invoice::getTemplateMessage('safety', 'en', 'sms')->update(['template' => 'new']);

    expect($invoice->getTemplateMessageText('safety', 'en', 'sms'))->toBe('new');
});
