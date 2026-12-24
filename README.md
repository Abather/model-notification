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
- `fallback_lang`: Default language if the requested one is missing (default: `ar`).
- `variables.strict_mode`: Throw exceptions if a variable is missing or undeclared (default: `false`).
- `variables.fallback_value`: Value used for missing variables in non-strict mode (default: `''`).
- `formatters`: Defaults for `currency`, `date`, `number`, and `truncate` (plus optional callables).
- `file_name`: Model attribute that stores the file path (default: `file`).
- `file_variables`: Variable names that resolve to the file URL (default: `file`, `file_path`, `attachment`).
- `cache.ttl`: How long to cache templates (default: `24 hours`).

---

## 🧪 Testing

We use **Pest** for testing. Run the suite to ensure everything is working correctly.

```bash
composer test
```

---

## 📄 License

The MIT License (MIT). See [License File](LICENSE.md) for more information.
