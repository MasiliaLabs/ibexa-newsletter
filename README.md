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
php bin/console doctrine:migrations:migrate
```

Import the routes of the application's routes:

```yaml
# config/routes/masilia_ibexa_newsletter.yaml
masilia_ibexa_newsletter:
    resource: '@MasiliaIbexaNewsletterBundle/Resources/config/routing.yaml'
```

## Configuration

The settings change from one site to the next: they go under `system`, for a siteaccess, a group of siteaccesses or `default`, and a site that does not say one leaves it to its group, then to `default`.

```yaml
masilia_ibexa_newsletter:
    system:
        default:
            enabled: true                       # the routes answer 404 on a site that does not turn it on
            from_address: news@example.org      # the address of the site in the registry (masilia/ibexa-sites) comes first
            subject: 'Confirm your subscription to {site_name}'
            list_name: 'our newsletter'          # what the visitor subscribed to, in the page that confirms it
            list_id: default                     # sites that give the same one share their subscribers
            confirmation_template: emails/subscription_confirmation.html.twig   # relative to the templates of the theme
            status_template: emails/subscription_status.html.twig
            rate_limit:
                subscribe: { limit: 5, interval: '1 minute' }     # needs symfony/rate-limiter
```

`php bin/console debug:config masilia_ibexa_newsletter` shows what is set.

## Coming from `masilia/ibexa-blocks`

The newsletter of `masilia/ibexa-blocks` (up to 0.9) is this package, with the same table (`app_subscriber`, adopted by the migrations: nothing is moved or made twice), the same URLs, and the same behaviour.

- **Settings:** `masilia_ibexa_blocks.newsletter.*`, `masilia_ibexa_blocks.rate_limit.subscribe` and `masilia_ibexa_blocks.forms.from_address` are still read, with a deprecation notice that names the new place. Move them to `masilia_ibexa_newsletter` when you can.
- **Routes:** `api_subscribe`, `subscription_confirm`, `subscription_unsubscribe` and `subscription_unsubscribe_confirmed` are aliases (deprecated) of `masilia_ibexa_newsletter_subscribe`, `…_confirm`, `…_unsubscribe` and `…_unsubscribe_confirmed`. The URLs are the same.
- **Contract:** `Masilia\Contracts\IbexaBlocks\Subscribers` is `Masilia\Contracts\IbexaNewsletter\Subscribers`.
- **Templates** of the theme (the confirmation mail, the status page, the page that asks to unsubscribe) work as they did.

## Support and contributing

- Issues: [github.com/MasiliaLabs/ibexa-newsletter/issues](https://github.com/MasiliaLabs/ibexa-newsletter/issues)
- Security: see [SECURITY.md](SECURITY.md)
- Contributing: see [CONTRIBUTING.md](CONTRIBUTING.md)

## License

MIT, see [LICENSE](LICENSE).
