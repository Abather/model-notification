<?php

use Abather\ModelNotification\DTOs\TemplateDTO;
use Abather\ModelNotification\Exceptions\DuplicatedTemplateException;
use Abather\ModelNotification\Exceptions\TemplateNotFoundException;
use Abather\ModelNotification\Models\NotificationTemplate;
use Abather\ModelNotification\Services\TemplateService;
use Abather\ModelNotification\Tests\TestCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Workbench\App\Models\Client;
use Workbench\App\Models\Invoice;

uses(TestCase::class);

const DEFAULT_RECEIVER = 'App\Models\User';

function receiverTemplate(string $text, $receiver = null, string $lang = 'en', string $channel = 'sms'): NotificationTemplate
{
    return Invoice::makeTemplateMessage()
        ->receiver($receiver)
        ->key('paid')
        ->channel($channel)
        ->lang($lang)
        ->template($text)
        ->save();
}

function receiverRow(array $overrides = []): array
{
    return array_merge([
        'model' => Invoice::class,
        'key' => 'paid',
        'lang' => 'en',
        'channel' => 'sms',
        'template' => 'text',
    ], $overrides);
}

it('uses the default receiver when none is given', function () {
    $fluent = Invoice::makeTemplateMessage()->key('a')->channel('sms')->lang('en')->template('x')->save();
    $eloquent = NotificationTemplate::create(receiverRow(['key' => 'b']));
    $service = app(TemplateService::class)->createTemplate(receiverRow(['key' => 'c']));
    DB::table('notification_templates')->insert(receiverRow(['key' => 'd']));

    expect($fluent->receiver)->toBe(DEFAULT_RECEIVER)
        ->and($eloquent->receiver)->toBe(DEFAULT_RECEIVER)
        ->and($service->receiver)->toBe(DEFAULT_RECEIVER)
        ->and(Invoice::getTemplateMessage('d', 'en', 'sms')?->receiver)->toBe(DEFAULT_RECEIVER);
});

it('uses the configured default receiver', function () {
    config()->set('model-notification.default_receiver', Client::class);

    expect(receiverTemplate('x')->receiver)->toBe(Client::class);
});

it('returns the text dedicated to each receiver', function () {
    receiverTemplate('For user [id]');
    receiverTemplate('For client [id]', Client::class);

    $invoice = Invoice::create(['id' => 5, 'amount' => 10]);
    $service = app(TemplateService::class);

    expect($invoice->getTemplateMessageText('paid', 'en', 'sms'))->toBe('For user 5')
        ->and($invoice->getTemplateMessageText('paid', 'en', 'sms', Client::class))->toBe('For client 5')
        ->and($invoice->getTemplateMessageText('paid', 'en', 'sms', new Client))->toBe('For client 5')
        ->and($service->renderTemplate('paid', 'en', 'sms', $invoice))->toBe('For user 5')
        ->and($service->renderTemplate('paid', 'en', 'sms', $invoice, Client::class))->toBe('For client 5')
        ->and($service->renderTemplate('paid', 'en', 'sms', $invoice, new Client))->toBe('For client 5');
});

it('keeps receivers apart in the shared template cache', function () {
    config()->set('cache.default', 'array'); // supports tags, so TemplateCache really caches
    receiverTemplate('user');
    receiverTemplate('client', Client::class);

    $invoice = Invoice::create(['id' => 5, 'amount' => 10]);
    $service = app(TemplateService::class);

    foreach (range(1, 2) as $attempt) {
        expect($service->renderTemplate('paid', 'en', 'sms', $invoice))->toBe('user')
            ->and($service->renderTemplate('paid', 'en', 'sms', $invoice, Client::class))->toBe('client');
    }
});

it('reads prob data and files per receiver', function () {
    receiverTemplate('user');
    Invoice::makeTemplateMessage()
        ->receiver(Client::class)
        ->key('paid')->channel('sms')->lang('en')->template('client')
        ->prob(['title' => 'Client [id]'])
        ->includeFile()
        ->save();

    $invoice = Invoice::create(['id' => 5, 'amount' => 10, 'file' => 'a.pdf']);

    expect($invoice->getTemplateMessageProb('paid', 'en', 'sms'))->toBe([])
        ->and($invoice->getTemplateMessageProb('paid', 'en', 'sms', receiver: Client::class))->toBe(['title' => 'Client 5'])
        ->and($invoice->getFile('paid', 'en', 'sms'))->toBeNull()
        ->and($invoice->getFile('paid', 'en', 'sms', receiver: Client::class))->toContain('a.pdf');
});

it('never falls back to another receiver', function () {
    receiverTemplate('user');
    $invoice = Invoice::create(['id' => 5, 'amount' => 10]);

    expect(Invoice::getTemplateMessage('paid', 'en', 'sms', Client::class))->toBeNull()
        ->and($invoice->getTemplateMessageText('paid', 'en', 'sms', Client::class))->toBe('')
        ->and(fn () => app(TemplateService::class)->getTemplate('paid', 'en', 'sms', $invoice, Client::class))
        ->toThrow(TemplateNotFoundException::class, Client::class);
});

it('keeps the language fallback within the receiver', function () {
    receiverTemplate('user en');
    receiverTemplate('client ar', Client::class, 'ar');

    $invoice = Invoice::create(['id' => 5, 'amount' => 10]);

    expect($invoice->getTemplateMessageText('paid', 'en', 'sms', Client::class))->toBe('client ar')
        ->and(app(TemplateService::class)->renderTemplate('paid', 'en', 'sms', $invoice, Client::class))->toBe('client ar');
});

it('rejects a duplicate for the same receiver', function () {
    receiverTemplate('first', Client::class);

    expect(fn () => receiverTemplate('second', Client::class))->toThrow(DuplicatedTemplateException::class, Client::class)
        ->and(fn () => NotificationTemplate::create(receiverRow(['receiver' => Client::class])))->toThrow(DuplicatedTemplateException::class)
        ->and(fn () => app(TemplateService::class)->createTemplate(receiverRow(['receiver' => Client::class])))->toThrow(DuplicatedTemplateException::class)
        ->and(fn () => DB::table('notification_templates')->insert(receiverRow(['receiver' => Client::class])))->toThrow(QueryException::class);
});

it('allows the same key and receiver on different channels', function () {
    receiverTemplate('sms', Client::class);
    receiverTemplate('email', Client::class, channel: 'email');

    expect(NotificationTemplate::forReceiver(Client::class)->count())->toBe(2);
});

it('rejects changing a receiver into an existing combination', function () {
    receiverTemplate('user');
    $client = receiverTemplate('client', Client::class);

    expect(fn () => $client->update(['receiver' => DEFAULT_RECEIVER]))->toThrow(DuplicatedTemplateException::class)
        ->and(fn () => app(TemplateService::class)->updateTemplate($client->id, ['receiver' => DEFAULT_RECEIVER]))
        ->toThrow(DuplicatedTemplateException::class);
});

it('keeps the receiver when only the text is updated', function () {
    $template = receiverTemplate('client', Client::class);

    app(TemplateService::class)->updateTemplate($template->id, ['template' => 'service']);
    expect($template->refresh()->receiver)->toBe(Client::class);

    Invoice::makeTemplateMessage($template->id)->template('fluent')->update();
    expect($template->refresh()->receiver)->toBe(Client::class);

    // Loaded without its receiver column
    NotificationTemplate::query()->select('id', 'template')->find($template->id)->update(['template' => 'partial']);
    expect($template->refresh()->receiver)->toBe(Client::class)
        ->and($template->template)->toBe('partial')
        ->and(TemplateDTO::update(1, [])->toFillableArray())->not->toHaveKey('receiver');
});

it('can change the receiver through the service', function () {
    $template = receiverTemplate('text');

    app(TemplateService::class)->updateTemplate($template->id, ['receiver' => new Client]);

    expect($template->refresh()->receiver)->toBe(Client::class);
});
