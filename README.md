# 🔔 Model Notification

[![Latest Version on Packagist](https://img.shields.io/packagist/v/abather/model-notification.svg?style=flat-square)](https://packagist.org/packages/abather/model-notification)
[![Total Downloads](https://img.shields.io/packagist/dt/abather/model-notification.svg?style=flat-square)](https://packagist.org/packages/abather/model-notification)
[![License](https://img.shields.io/packagist/l/abather/model-notification.svg?style=flat-square)](LICENSE.md)

**Stop hardcoding notification strings.** Model Notification gives you a powerful, database-driven way to manage dynamic notification templates for your Eloquent models.

Supports variable replacement, multi-language fallbacks, and file attachments—all with a fluent, developer-friendly API.

---

## ✨ Features

- 📝 **Dynamic Templates** - Manage templates in your database, not your code.
- 🔄 **Smart Variables** - Inject model attributes `[id]`, relationships `[user->name]`, and even method results `[total()]`.
- 🔒 **Declared Variables** - Whitelist variables per model with `$templateVariables`, reject typos on save, and feed a Filament picker.
- 🎨 **Formatters** - Pipe values through `[amount|currency]`, `[created_at|date:Y-m-d]`, `[name|truncate:20]`, and custom formatters.
- 👥 **Receivers** - Give each receiver (`User`, `Client`, ...) its own text for the same event.
- 📎 **Attachments & File Links** - Attach files and resolve `[file_path]` to the stored file URL.
- 🌍 **Localization & Enums** - Automatic language fallback plus typed `Channel` and `Language` enums.
- 💾 **Caching & Performance** - Built-in caching for high-speed retrieval.
- ✅ **Validation** - Catch syntax errors, unknown formatters, and undeclared variables before they reach your users.

---

## 🚀 Quick Start

### 1. Install via Composer

```bash
composer require abather/model-notification
```

### 2. Publish Migrations

```bash
php artisan vendor:publish --tag="model-notification-migrations"
php artisan migrate
```

### 3. Prepare Your Model

Add the `Notifier` trait and interface to any model you want to send notifications for (e.g., `Invoice`, `Order`, `User`).

```php
use Abather\ModelNotification\Contracts\Notifier;
use Abather\ModelNotification\Notifier as NotifierTrait;
use Illuminate\Database\Eloquent\Model;

class Invoice extends Model implements Notifier
{
    use NotifierTrait;
}
```

### 4. Create & Use a Template

```php
// 1. Create a template (usually in a seeder or admin panel)
Invoice::makeTemplateMessage()
    ->key('invoice_paid')
    ->channel('email')
    ->lang('en')
    ->template('Hi [client->name], your payment of [formatted_amount] for invoice #[id] was received.')
    ->save();

// 2. Fetch the message for a specific invoice
$invoice = Invoice::find(1);
$message = $invoice->getTemplateMessageText('invoice_paid', 'en', 'email');

// Output: "Hi John Doe, your payment of $150.00 for invoice #1001 was received."
```

---

## 📚 Variable Syntax

The real power lies in how you can use variables in your templates.

| Type | Syntax | Description | Example |
| :--- | :--- | :--- | :--- |
| **Attribute** | `[column_name]` | Value of a model column | `Invoice #[id]` |
| **Relationship** | `[relation->col]` | Value from a related model | `Thanks, [user->name]` |
| **Method** | `[method()]` | Result of a method call | `Total: [calculateTotal()]` |
| **File** | `[file_path]` | URL of the file stored on the model | `Download: [file_path]` |
| **Formatter** | `[variable\|formatter]` | Format any resolved value | `Total: [amount\|currency]` |

> **Note:** You can customize the start (`[`) and end (`]`) delimiters in the config file.

---

## 🛠️ Advanced Usage

### Receivers
The same event can have different text for each receiver. Every template is dedicated to one receiver class; when you don't specify one, it is `App\Models\User`.

```php
Invoice::makeTemplateMessage()
    ->receiver(Client::class)
    ->key('invoice_paid')
    ->channel('sms')
    ->lang('en')
    ->template('Thank you, we received your payment for invoice #[id].')
    ->save();

$invoice->getTemplateMessageText('invoice_paid', 'en', 'sms');                // User template
$invoice->getTemplateMessageText('invoice_paid', 'en', 'sms', Client::class); // Client template
$invoice->getTemplateMessageText('invoice_paid', 'en', 'sms', $client);       // a model instance works too

// These already have a fourth parameter, so name the receiver
$invoice->getTemplateMessageProb('invoice_paid', 'en', 'push', receiver: $client);
$invoice->getFile('invoice_paid', 'en', 'email', receiver: $client);

NotificationTemplate::forReceiver(Client::class)->get();
```

A missing template never falls back to another receiver's text; only the language falls back. A template is unique per model, key, language, channel, and receiver.

`getTemplateMessages()` returns the templates of all receivers. Change the default with `default_receiver` in the config, before running the migration.

### Including Files
Need to send a PDF or image? Just chain `includeFile()` when creating the template. File variables (`file_path`, `file`, `attachment`, or your model's `$file_name` attribute) render the stored file's URL in template text too.

```php
Invoice::makeTemplateMessage()
    ->key('invoice_sent')
    ->channel('email')
    ->lang('en')
    ->template('Here is your invoice #[id]: [file_path]')
    ->includeFile() // <--- Enables file attachment
    ->save();

// [file_path] renders Storage::url($invoice->file)
$text = $invoice->getTemplateMessageText('invoice_sent', 'en', 'email');

// Retrieve file URL later
$url = $invoice->getFile('invoice_sent', 'en', 'email');
```

By default the path is read from the `file` attribute (`config('model-notification.file_name')`). Override it with `public static $file_name = 'attachment';` on the model, or define your own `getFilePath()` method. Set `prevent_including_file` (or `public static $prevent_including_file = true`) to disable file variables and attachments.

### Declared Variables per Model
To lock down what a model exposes to templates, declare `public static array $templateVariables`. Only those variables can be rendered, methods outside the list are never called, and saving a template with an undeclared variable throws `TemplateValidationException`.

```php
class Invoice extends Model implements Notifier
{
    use NotifierTrait;

    public static array $templateVariables = [
        'id',
        'client->name',
        'formattedAmount()',
    ];
}
```

You can also declare labels, which makes the list ready for a Filament variable picker:

```php
public static array $templateVariables = [
    'id' => 'Invoice ID',
    'client->name' => 'Client name',
    'formattedAmount()' => 'Formatted total',
];

Invoice::getTemplateVariables();       // ['id', 'client->name', 'formattedAmount()']
Invoice::getTemplateVariableOptions(); // ['id' => 'Invoice ID', ...]
```

Models without `$templateVariables` keep the permissive behavior.

### Formatters
Pipe any variable through one or more formatters using `|`. Arguments are passed after `:`.

```php
'template' => 'Total: [amount|currency] — due [created_at|date:Y-m-d], ref [id|truncate:8]'
```

| Formatter | Default | Inline arguments | Example |
| :--- | :--- | :--- | :--- |
| `currency` | `symbol`, `decimals`, separators, `position` from config | `symbol`, `decimals` | `[amount\|currency]`, `[amount\|currency:€:0]` |
| `date` | `format` from config | Any PHP date format | `[created_at\|date:Y/m/d]` |
| `number` | `decimals`, `thousands_separator` from config | `decimals`, `thousands`, `decimal` | `[amount\|number:2]` |
| `truncate` | `length`, `suffix` from config | `length`, `suffix` | `[client->name\|truncate:20]` |

Formatters are validated when a template is saved (unknown formatter names are rejected) and can be chained: `[amount|currency|truncate:12]`.

Arabic formatting fits right into `config/model-notification.php`:

```php
'formatters' => [
    'currency' => ['symbol' => 'ر.س', 'decimals' => 2, 'position' => 'after'],
    'date' => ['format' => 'Y/m/d'],
    'number' => ['decimals' => 2, 'thousands_separator' => '٬', 'decimal_separator' => '٫'],
],
```

Custom formatters can be registered on the resolver or configured as a callable:

```php
$resolver->registerFormatter('upper', fn ($value) => strtoupper((string) $value));
// or in config: 'formatters' => ['upper' => fn ($value, $args) => strtoupper((string) $value)]
```

### Enums for Channel and Language
Pass `Channel` and `Language` enums anywhere strings are accepted — template creation, rendering, prob data, files, service calls, and scopes.

```php
use Abather\ModelNotification\Enums\Channel;
use Abather\ModelNotification\Enums\Language;

Invoice::makeTemplateMessage()
    ->key('invoice_paid')
    ->channel(Channel::Sms)
    ->lang(Language::En)
    ->template('Paid: [amount|currency]')
    ->save();

$invoice->getTemplateMessageText('invoice_paid', Language::En, Channel::Sms);

Channel::values();  // ['email', 'sms', 'push', ...]
Channel::options(); // ['email' => 'Email', 'sms' => 'SMS', ...]
Language::options(); // ['ar' => 'العربية', 'en' => 'English', ...]
```

### Extra Data (Prob)
Sometimes you need dynamic data that isn't on the model, like a custom subject line or icon.

```php
Invoice::makeTemplateMessage()
    ->key('push_notification')
    ->template('New Order Received')
    ->prob([
        'title'   => 'Order #[id]',
        'icon'    => 'cart',
        'deep_link' => 'app://orders/[id]'
    ])
    ->save();

// Retrieve parsed data
$data = $invoice->getTemplateMessageProb('push_notification', 'en', 'push');
// Result: ['title' => 'Order #1001', 'icon' => 'cart', 'deep_link' => 'app://orders/1001']
```


## ⚙️ Configuration

Publish the config file to customize caching, validation rules, and strict mode settings.

```bash
php artisan vendor:publish --tag="model-notification-config"
```

Useful options:
- `default_receiver`: Receiver class used when none is given (default: `App\Models\User`).
- `fallback_lang`: Default language if the requested one is missing (default: `ar`).
- `variables.strict_mode`: Throw exceptions if a variable is missing or undeclared (default: `false`).
- `variables.fallback_value`: Value used for missing variables in non-strict mode (default: `''`).
- `formatters`: Defaults for `currency`, `date`, `number`, and `truncate` (plus optional callables).
- `file_name`: Model attribute that stores the file path (default: `file`).
- `file_variables`: Variable names that resolve to the file URL (default: `file`, `file_path`, `attachment`).
- `cache.ttl`: How long to cache templates (default: `24 hours`).

---

## ⬆️ Upgrading Guide

Follow these steps when upgrading an existing installation. Fresh installs can ignore them.

### Step 1 — Update the package

```bash
composer update abather/model-notification
```

If you published `config/model-notification.php` earlier, merge the new `formatters` options documented under [Configuration](#️-configuration). Existing config keys keep working without changes.

### Step 2 — Add the receiver column (required)

Version 2.0 reads the new `receiver` column, so run the migration together with the deploy.

1. Back up the `notification_templates` table.
2. If your user model is not `App\Models\User`, set `default_receiver` in `config/model-notification.php` first. Existing templates get this value.
3. Publish and run the migration:

```bash
php artisan vendor:publish --tag="model-notification-migrations"
php artisan migrate
```

The migration also adds a unique index on model, language, key, channel, and receiver:

- If you have duplicate templates, it stops before changing anything and lists them. Keep one row of each and run it again.
- To fit MySQL's index limit, it shortens `model` to 200 characters, `lang` to 20, and `channel` to 50.

If you have a template form (for example in Filament), add a select for `receiver`.

### Step 3 — Audit existing templates before deploying

Saving and updating templates now runs `TemplateValidator`, and rendering blocks undeclared or unsafe variables. Check your existing rows first, for example with `php artisan tinker` or a one-off command:

```php
use Abather\ModelNotification\Models\NotificationTemplate;
use Abather\ModelNotification\Validators\TemplateValidator;

$validator = new TemplateValidator();

NotificationTemplate::query()->each(function (NotificationTemplate $template) use ($validator) {
    $result = $validator->validate($template->template, $template->model);

    foreach ($result->getErrors() as $error) {
        echo "#{$template->id} [{$template->model}] {$error}" . PHP_EOL;
    }
});
```

Fix every reported template before deploying. Common causes:

- Invalid bracket syntax or invalid characters in variable names.
- Unknown formatter names after `|` (see Step 5).
- Variables missing from the model's `$templateVariables` list (only if you also add that list in the same deploy).

### Step 4 — Adopt declared variables (optional, recommended)

Add `public static array $templateVariables` to each model to lock down what templates can access. Include every base variable your templates use:

```php
class Invoice extends Model implements Notifier
{
    use NotifierTrait;

    public static array $templateVariables = [
        'id',
        'amount',
        'created_at',
        'client->name',
        'formattedAmount()',
        'file_path',
    ];
}
```

Declare the base variable for formatted values (`amount`, not `amount|currency`). Existing templates using anything outside the list will fail validation on save and resolve to `variables.fallback_value` at render time; run the audit from Step 3 to spot them. You can enable `variables.strict_mode = true` in staging first to catch missing or undeclared variables at render time.

### Step 5 — Review templates for behaviour changes

| Change | What to do |
| :--- | :--- |
| `\|` inside `[...]` is now a formatter chain | Remove literal pipes, or adopt formatters such as `[amount\|currency]`, `[created_at\|date:Y-m-d]`, or `[name\|truncate:20]`. |
| `[file]`, `[file_path]`, `[attachment]` now return the file URL | If you need the raw path, add a custom method variable that returns `getFileValue()` (or your own accessor). |
| Eloquent `Model` methods (`[delete()]`, `[save()]`, `[update()]`, ...) are always blocked | Replace them with your own model methods and declare them in `$templateVariables`. |
| Resolved values are not re-scanned for variables | Templates relying on a value such as a client name containing `[id]` to expand further must be changed so the final text is stored directly. |
| Saving/updating templates now validates them | Fix every error from Step 3 before deploying; `TemplateMessage::save()` / `update()` and `TemplateService::createTemplate()` / `updateTemplate()` throw `TemplateValidationException`. |
| Templates are cached once per request or queued job | Saves and deletes through Eloquent flush the store automatically. After bulk query-builder updates, call `app(\Abather\ModelNotification\Support\TemplateStore::class)->flush()`. |

Note on files: `getFilePath()` and `getFileObject()` now read the path from the attribute named by `file_name` / `static::$file_name` (previously the attribute *name* was passed to `Storage`). Update any custom override that still assumes the old behaviour.

### Step 6 — Update custom implementations and overrides

- Custom `TemplateCacheInterface` / `TemplateRepositoryInterface` implementations: add `Model|string|null $receiver = null` as the last parameter of `findByKey()` and `exists()`, and filter by it.
- Custom `TemplateCacheInterface` / `TemplateRepositoryInterface` implementations: widen `$lang` and `$channel` in `findByKey()` and `exists()` to `string|BackedEnum`, and normalize with `Abather\ModelNotification\Support\Normalizer::string($lang)` if needed.
- Custom subclasses overriding `TemplateValidator::validate()` or `TemplateService::validateTemplate()`: widen `$model` to `Model|string|null`.
- Custom `getFilePath()` / `getFileObject()` overrides: make sure they return the URL/object for the model's actual file attribute (the defaults now use `getFileValue()`).

### Step 7 — Clear caches and verify

```bash
php artisan config:clear
php artisan cache:clear
composer test
```

Smoke-test rendering for each channel and language you use. If you need to roll back, delete the templates of non-default receivers, then revert the package version; older versions ignore the `receiver` column.

---
## 🧪 Testing

We use **Pest** for testing. Run the suite to ensure everything is working correctly.

```bash
composer test
```

---

## 📄 License

The MIT License (MIT). See [License File](LICENSE.md) for more information.
