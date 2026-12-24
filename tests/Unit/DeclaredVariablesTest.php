<?php

use Abather\ModelNotification\Exceptions\TemplateValidationException;
use Abather\ModelNotification\Exceptions\VariableResolutionException;
use Abather\ModelNotification\Models\NotificationTemplate;
use Abather\ModelNotification\Notifier as NotifierTrait;
use Abather\ModelNotification\Services\TemplateService;
use Abather\ModelNotification\Tests\TestCase;
use Abather\ModelNotification\Validators\TemplateValidator;
use Illuminate\Database\Eloquent\Model;
use Workbench\App\Models\Client;
use Workbench\App\Models\StrictInvoice;

uses(TestCase::class);

beforeEach(function () {
    NotificationTemplate::query()->delete();
});

function makeStrictTemplate(string $text): NotificationTemplate
{
    return StrictInvoice::makeTemplateMessage()
        ->key('declared')
        ->channel('sms')
        ->lang('en')
        ->template($text)
        ->save();
}

function makeStrictInvoice(float $amount = 500.00, ?string $clientName = 'Jane Doe'): StrictInvoice
{
    $clientId = null;

    if ($clientName !== null) {
        $clientId = Client::create(['name' => $clientName])->id;
    }

    return StrictInvoice::forceCreate([
        'amount' => $amount,
        'client_id' => $clientId,
    ]);
}

it('renders declared variables, relationships, methods, and formatters', function () {
    makeStrictTemplate('Invoice #[id] for [amount] ([client->name]): [formattedAmount()] / [amount|currency]');

    $invoice = makeStrictInvoice();

    expect($invoice->getTemplateMessageText('declared', 'en', 'sms'))
        ->toBe('Invoice #' . $invoice->id . ' for 500 (Jane Doe): $500.00 / $500.00');
});

it('does not resolve undeclared variables', function () {
    config(['model-notification.variables.fallback_value' => 'N/A']);

    NotificationTemplate::create([
        'model' => StrictInvoice::class,
        'key' => 'declared',
        'channel' => 'sms',
        'lang' => 'en',
        'template' => 'File: [file] Client email: [client->email]',
    ]);

    $invoice = makeStrictInvoice();

    expect($invoice->getTemplateMessageText('declared', 'en', 'sms'))
        ->toBe('File: N/A Client email: N/A');
});

it('throws for undeclared variables in strict mode', function () {
    config(['model-notification.variables.strict_mode' => true]);

    NotificationTemplate::create([
        'model' => StrictInvoice::class,
        'key' => 'declared',
        'channel' => 'sms',
        'lang' => 'en',
        'template' => 'Client email: [client->email]',
    ]);

    $invoice = makeStrictInvoice();

    expect(fn () => $invoice->getTemplateMessageText('declared', 'en', 'sms'))
        ->toThrow(VariableResolutionException::class);
});

it('never calls methods that are not declared even when method calls are allowed', function () {
    config([
        'model-notification.variables.allow_method_calls' => true,
        'model-notification.variables.whitelisted_methods' => ['*'],
    ]);

    NotificationTemplate::create([
        'model' => StrictInvoice::class,
        'key' => 'declared',
        'channel' => 'sms',
        'lang' => 'en',
        'template' => '[delete()]',
    ]);

    $invoice = makeStrictInvoice();

    expect($invoice->getTemplateMessageText('declared', 'en', 'sms'))->toBe('');
    expect(StrictInvoice::count())->toBe(1);
});

it('rejects saving a template with an undeclared variable', function () {
    expect(fn () => makeStrictTemplate('Hello [client->nmae]'))
        ->toThrow(TemplateValidationException::class);

    expect(NotificationTemplate::count())->toBe(0);
});

it('rejects updating a template with an undeclared variable through the service', function () {
    $service = app(TemplateService::class);

    $template = $service->createTemplate([
        'model' => StrictInvoice::class,
        'key' => 'declared',
        'lang' => 'en',
        'channel' => 'sms',
        'template' => 'Hello [client->name]',
    ]);

    expect(fn () => $service->updateTemplate($template->id, [
        'template' => 'Hello [client->nmae]',
    ]))->toThrow(TemplateValidationException::class);
});

it('rejects undeclared variables when creating a template through the service', function () {
    $service = app(TemplateService::class);

    expect(fn () => $service->createTemplate([
        'model' => StrictInvoice::class,
        'key' => 'declared',
        'lang' => 'en',
        'channel' => 'sms',
        'template' => 'Hello [client->nmae]',
    ]))->toThrow(TemplateValidationException::class);
});

it('validates declared variables in the validator', function () {
    $validator = new TemplateValidator();

    $valid = $validator->validate('Hi [client->name], total [amount|currency] on [created_at|date:Y-m-d]', StrictInvoice::class);
    $invalid = $validator->validate('Hi [client->nmae]', StrictInvoice::class);

    expect($valid->isValid())->toBeTrue()
        ->and($invalid->isValid())->toBeFalse()
        ->and($invalid->getErrors()->implode(' '))->toContain("Variable 'client->nmae' is not declared");
});

it('exposes declared variables for a variable picker', function () {
    expect(StrictInvoice::getTemplateVariables())->toBe([
        'id',
        'amount',
        'created_at',
        'client->name',
        'formattedAmount()',
    ])->and(StrictInvoice::getTemplateVariableOptions())->toBe([
        'id' => 'id',
        'amount' => 'amount',
        'created_at' => 'created_at',
        'client->name' => 'client->name',
        'formattedAmount()' => 'formattedAmount()',
    ]);
});

it('supports labeled declared variables for pickers', function () {
    $model = new class extends Model {
        use NotifierTrait;

        public static array $templateVariables = [
            'id' => 'Invoice ID',
            'amount' => 'Amount',
        ];
    };

    expect($model::getTemplateVariables())->toBe(['id', 'amount'])
        ->and($model::getTemplateVariableOptions())->toBe([
            'id' => 'Invoice ID',
            'amount' => 'Amount',
        ]);
});

it('does not restrict models without declared variables', function () {
    expect(\Workbench\App\Models\Invoice::hasDeclaredTemplateVariables())->toBeFalse()
        ->and(\Workbench\App\Models\Invoice::getTemplateVariables())->toBe([])
        ->and(\Workbench\App\Models\Invoice::getTemplateVariableOptions())->toBe([]);
});
