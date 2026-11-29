# masilia/ibexa-newsletter

The newsletter of an Ibexa DXP 5 site: subscribers and their lists (with a confirmation by e-mail), campaigns made from Ibexa content and sent through Symfony Messenger, statistics, and an admin to run it all.

> **Work in progress.** The package is being built in steps: first the newsletter of [`masilia/ibexa-blocks`](https://github.com/MasiliaLabs/ibexa-blocks) (subscribe, confirm, unsubscribe) moves here without any change of behaviour; then the admin of the subscribers, the campaigns and their sending, the statistics, and the assistant. See the [CHANGELOG](CHANGELOG.md) for what is there.

## Requirements

- PHP 8.3 or 8.4
- Ibexa DXP 5.0 (`ibexa/core`), with `doctrine/orm` and `doctrine/doctrine-migrations-bundle`
- MySQL or MariaDB
- Symfony Mailer (and Messenger for the campaigns)

## Installation

```bash
composer require masilia/ibexa-newsletter
```

## Support and contributing

- Issues: [github.com/MasiliaLabs/ibexa-newsletter/issues](https://github.com/MasiliaLabs/ibexa-newsletter/issues)
- Security: see [SECURITY.md](SECURITY.md)
- Contributing: see [CONTRIBUTING.md](CONTRIBUTING.md)

## License

MIT, see [LICENSE](LICENSE).
