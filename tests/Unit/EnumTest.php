<?php

use Abather\ModelNotification\Enums\Channel;
use Abather\ModelNotification\Enums\Language;
use Abather\ModelNotification\Models\NotificationTemplate;
use Abather\ModelNotification\Services\TemplateService;
use Abather\ModelNotification\Tests\TestCase;
use Workbench\App\Models\Invoice;

uses(TestCase::class);

beforeEach(function () {
    NotificationTemplate::query()->delete();
});

it('stores enum values when creating templates', function () {
    $template = Invoice::makeTemplateMessage()
        ->key('enum_key')
        ->channel(Channel::Sms)
        ->lang(Language::En)
        ->template('Hello [id]')
        ->save();

    expect($template->channel)->toBe('sms')
        ->and($template->lang)->toBe('en');
});

it('accepts enums when reading and rendering templates', function () {
    NotificationTemplate::create([
        'model' => Invoice::class,
        'key' => 'enum_key',
        'channel' => 'sms',
        'lang' => 'en',
        'template' => 'Hello #[id]',
    ]);

    $invoice = Invoice::forceCreate(['id' => 77, 'amount' => 10]);

    expect(Invoice::getTemplateMessage('enum_key', Language::En, Channel::Sms))->not->toBeNull()
        ->and($invoice->getTemplateMessageText('enum_key', Language::En, Channel::Sms))->toBe('Hello #77')
        ->and($invoice->getTemplateMessageText('enum_key', 'en', Channel::Sms))->toBe('Hello #77');
});

it('accepts enums in prob data and files', function () {
    Invoice::makeTemplateMessage()
        ->key('enum_push')
        ->channel(Channel::Push)
        ->lang(Language::Ar)
        ->template('Template [id]')
        ->prob(['title' => 'Title #[id]'])
        ->includeFile()
        ->save();

    $invoice = Invoice::forceCreate([
        'id' => 9,
        'amount' => 10,
        'file' => 'invoices/9.pdf',
    ]);

    expect($invoice->getTemplateMessageProb('enum_push', Language::Ar, Channel::Push, 'title'))
        ->toBe('Title #9');

    expect($invoice->getFile('enum_push', Language::Ar, Channel::Push))
        ->toContain('invoices/9.pdf');
});

it('accepts enums in the template service', function () {
    $service = app(TemplateService::class);

    $template = $service->createTemplate([
        'model' => Invoice::class,
        'key' => 'service_key',
        'lang' => Language::En,
        'channel' => Channel::Email,
        'template' => 'Total [amount|currency]',
    ]);

    $invoice = Invoice::forceCreate(['amount' => 12.5]);

    expect($template->lang)->toBe('en')
        ->and($template->channel)->toBe('email')
        ->and($service->getTemplate('service_key', Language::En, Channel::Email, $invoice))->not->toBeNull()
        ->and($service->renderTemplate('service_key', Language::En, Channel::Email, $invoice))->toBe('Total $12.50');
});

it('accepts enums in model scopes', function () {
    NotificationTemplate::create([
        'model' => Invoice::class,
        'key' => 'scope_key',
        'channel' => 'sms',
        'lang' => 'en',
        'template' => 'Hi',
    ]);

    expect(NotificationTemplate::forLang(Language::En)->forChannel(Channel::Sms)->count())->toBe(1)
        ->and(NotificationTemplate::forLang(Language::Ar)->forChannel(Channel::Sms)->count())->toBe(0);
});

it('exposes enum helpers', function () {
    expect(Channel::values())->toContain('sms', 'email', 'push')
        ->and(Channel::Sms->value)->toBe('sms')
        ->and(Channel::Sms->label())->toBe('SMS')
        ->and(Channel::options()['email'])->toBe('Email')
        ->and(Language::values())->toContain('ar', 'en')
        ->and(Language::Ar->label())->toBe('العربية')
        ->and(Language::options()['ar'])->toBe('العربية');
});
