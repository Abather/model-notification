# Changelog

All notable changes to `model-notification` will be documented in this file.

## 2.0.0

### Added

- Templates have a `receiver` (default `App\Models\User`), so each receiver can have its own text: `->receiver(Client::class)`, an optional receiver on every lookup, `forReceiver()`, and the `default_receiver` config.
- Unique index on model, language, key, channel, and receiver.
- `illuminate/database` and `illuminate/support` are declared as dependencies.

### Changed

- **Breaking:** a new migration must be published and run. See the upgrading guide in the README.
- **Breaking:** `findByKey()` and `exists()` on `TemplateCacheInterface` and `TemplateRepositoryInterface` accept a receiver.
- Editing a template into an existing combination throws `DuplicatedTemplateException`.
