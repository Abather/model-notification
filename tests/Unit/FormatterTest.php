<?php

use Abather\ModelNotification\Exceptions\VariableResolutionException;
use Abather\ModelNotification\Models\NotificationTemplate;
use Abather\ModelNotification\Resolvers\MethodVariableResolver;
use Abather\ModelNotification\Resolvers\RelationshipVariableResolver;
use Abather\ModelNotification\Resolvers\SimpleVariableResolver;
use Abather\ModelNotification\Resolvers\VariableResolver;
use Abather\ModelNotification\Tests\TestCase;
use Abather\ModelNotification\Validators\TemplateValidator;
use Workbench\App\Models\Client;
use Workbench\App\Models\Invoice;

uses(TestCase::class);

beforeEach(function () {
    NotificationTemplate::query()->delete();
});

function makeFormatterTemplate(string $text): void
{
    Invoice::makeTemplateMessage()
        ->key('formatted')
        ->channel('sms')
        ->lang('en')
        ->template($text)
        ->save();
}

function makeFormatterInvoice(float $amount = 1234.50, string $createdAt = '2026-12-24 09:30:00'): Invoice
{
    $invoice = Invoice::forceCreate([
        'amount' => $amount,
    ]);

    $invoice->created_at = $createdAt;
    $invoice->save();

    return $invoice->fresh();
}

it('formats currency with config defaults', function () {
    makeFormatterTemplate('Total: [amount|currency]');

    $invoice = makeFormatterInvoice();

    expect($invoice->getTemplateMessageText('formatted', 'en', 'sms'))
        ->toBe('Total: $1,234.50');
});

it('formats currency with inline symbol and decimals', function () {
    makeFormatterTemplate('[amount|currency:€:0]');

    $invoice = makeFormatterInvoice();

    expect($invoice->getTemplateMessageText('formatted', 'en', 'sms'))
        ->toBe('€1,235');
});

it('formats numbers', function () {
    makeFormatterTemplate('[amount|number:2]');

    $invoice = makeFormatterInvoice();

    expect($invoice->getTemplateMessageText('formatted', 'en', 'sms'))
        ->toBe('1,234.50');
});

it('formats dates with config and inline formats', function () {
    makeFormatterTemplate('[created_at|date] | [created_at|date:Y/m/d] | [created_at|date:H:i:s]');

    $invoice = makeFormatterInvoice();

    expect($invoice->getTemplateMessageText('formatted', 'en', 'sms'))
        ->toBe('2026-12-24 09:30:00 | 2026/12/24 | 09:30:00');
});

it('truncates values', function () {
    makeFormatterTemplate('[formattedAmount()|truncate:3]');

    $invoice = makeFormatterInvoice(500.00);

    expect($invoice->getTemplateMessageText('formatted', 'en', 'sms'))
        ->toBe('$50...');
});

it('chains formatters left to right', function () {
    makeFormatterTemplate('[amount|currency|truncate:8]');

    $invoice = makeFormatterInvoice();

    expect($invoice->getTemplateMessageText('formatted', 'en', 'sms'))
        ->toBe('$1,234.5...');
});

it('uses Arabic number, currency, and date config formats', function () {
    config([
        'model-notification.formatters.currency.symbol' => 'ر.س',
        'model-notification.formatters.currency.position' => 'after',
        'model-notification.formatters.currency.decimals' => 2,
        'model-notification.formatters.currency.thousands_separator' => '٬',
        'model-notification.formatters.currency.decimal_separator' => '٫',
        'model-notification.formatters.number.decimals' => 2,
        'model-notification.formatters.number.thousands_separator' => '٬',
        'model-notification.formatters.number.decimal_separator' => '٫',
        'model-notification.formatters.date.format' => 'Y/m/d',
    ]);

    makeFormatterTemplate('[amount|currency] | [amount|number] | [created_at|date]');

    $invoice = makeFormatterInvoice();

    expect($invoice->getTemplateMessageText('formatted', 'en', 'sms'))
        ->toBe('1٬234٫50 ر.س | 1٬234٫50 | 2026/12/24');
});

it('validates formatter names when saving templates', function () {
    $validator = new TemplateValidator();

    $valid = $validator->validate('Total: [amount|currency], on [created_at|date:Y-m-d]');
    $invalid = $validator->validate('Total: [amount|unknown]');
    $empty = $validator->validate('Total: [amount|]');

    expect($valid->isValid())->toBeTrue()
        ->and($invalid->isValid())->toBeFalse()
        ->and($invalid->getErrors()->implode(' '))->toContain("Unknown formatter 'unknown'")
        ->and($empty->isValid())->toBeFalse()
        ->and($empty->getErrors()->implode(' '))->toContain('Empty formatter');
});

it('falls back on unknown formatters at runtime and throws in strict mode', function () {
    $invoice = makeFormatterInvoice();
    $resolver = new VariableResolver([
        new SimpleVariableResolver(),
        new RelationshipVariableResolver(),
        new MethodVariableResolver(),
    ]);

    config(['model-notification.variables.fallback_value' => 'N/A']);

    expect($resolver->resolve('[amount|unknown]', $invoice, 'test', 'en', 'sms'))->toBe('N/A');

    config(['model-notification.variables.strict_mode' => true]);

    expect(fn () => $resolver->resolve('[amount|unknown]', $invoice, 'test', 'en', 'sms'))
        ->toThrow(VariableResolutionException::class);
});

it('supports custom formatters registered on the resolver', function () {
    $client = Client::create(['name' => 'John Doe']);
    $invoice = Invoice::forceCreate(['amount' => 10, 'client_id' => $client->id]);

    $resolver = new VariableResolver([
        new SimpleVariableResolver(),
        new RelationshipVariableResolver(),
        new MethodVariableResolver(),
    ]);

    $resolver->registerFormatter('upper', fn ($value) => strtoupper((string) $value));

    expect($resolver->resolve('[client->name|upper]', $invoice, 'test', 'en', 'sms'))->toBe('JOHN DOE');
});
