# Upgrade guide

What to change in your project when you move to a version that breaks something. The full list of changes is in the [CHANGELOG](CHANGELOG.md).

## From 1.0.0-beta.2 to 1.0.0

- `composer require masilia/ibexa-newsletter:^1.0` (the betas needed the `@beta` flag; the stable version does not). Coming from 1.0.0-rc.1 there is nothing to change.
- Requires `masilia/ibexa-admin-kit` `^1.0` (it was `^0.2.4`) and PHP `^8.3`. Update them together: `composer update masilia/ibexa-newsletter masilia/ibexa-admin-kit`. A project that requires the kit itself has to raise its constraint.
- Rebuild the admin after updating (`php bin/console ibexa:encore:compile`) and hard-reload the page.
- No new table, no new migration, nothing changes in the configuration, the routes, the commands or the capabilities.

## From 1.0.0-beta.1 to 1.0.0-beta.2

1. **`confirmation_template` and `status_template` are gone.** The confirmation mail and the status page are found at fixed paths through the design engine: `emails/subscription_confirmation.html.twig` and `emails/subscription_status.html.twig`. If your configuration set them to other names, move the files to those paths under `templates/themes/<design>/` and delete the two settings (`cache:clear` says `Unrecognized option` while they stay). The package now ships a default for each.
2. **A campaign has no `template`.** The field is gone from the form and the API, and `defaultTemplate` from the list; the mail is always `emails/newsletter/campaign.html.twig`. A campaign that named another template now gets the default `emails/newsletter/campaign.html.twig`: write your template at that path in the theme (it then applies to every campaign of that design). Run `doctrine:migrations:migrate` (`Version20261206000000` drops the column `masilia_newsletter_campaign.template`; a rollback puts it back with the default).
3. **New:** `mail_tokens` (the colours, font and logo of a site, see the README), the subscribe window `modals/subscribe-popup.twig` with its public assets (run `assets:install`), and `masilia_newsletter()` for your own templates. With `masilia/ibexa-blocks` 0.12 the layout no longer includes any window: add a `modals` block to the layout of your design (see its UPGRADE).

## From the newsletter of `masilia/ibexa-blocks` (0.9 and before)

The newsletter now lives here; `masilia/ibexa-blocks` 0.10 no longer has it. Nothing is lost: the subscribers are the same rows (the table `app_subscriber` is renamed `masilia_newsletter_subscriber` by a migration, like the other tables of the package), and the URLs and the behaviour are the same. Run `doctrine:migrations:migrate` (or execute `Masilia\Bundle\IbexaNewsletter\Migrations\Version20261205000000`) before the code runs; anything of yours that reads `app_subscriber` directly (a report, a view, an export) must use the new name. Update the three packages together:

```bash
composer require masilia/ibexa-newsletter masilia/ibexa-blocks:^0.10 masilia/ibexa-ai-craft:^4.0
```

1. **Enable the bundle** (`config/bundles.php`; Flex does it) and **import the routes of this package instead of `routing_newsletter.yaml` of blocks**:

   ```yaml
   # before
   masilia_ibexa_blocks_newsletter:
       resource: '@MasiliaIbexaBlocksBundle/Resources/config/routing_newsletter.yaml'
   # after
   masilia_ibexa_newsletter:
       resource: '@MasiliaIbexaNewsletterBundle/Resources/config/routing.yaml'
   ```
2. **Migrate the database**: `php bin/console doctrine:migrations:migrate`. The migrations adopt the existing table (they add columns and tables, never move or drop data); the subscribers that exist get their list and a proof of consent marked `legacy`. If your project runs other migrations that you do not want to run now, run these by version (`doctrine:migrations:execute --up`).
3. **Settings**: move `masilia_ibexa_blocks.system.<scope>.newsletter` and `rate_limit.subscribe` to `masilia_ibexa_newsletter.system.<scope>` (same names), and `forms.from_address` as the `from_address` of the newsletter if it was the sender: they are **not read any more**, and `masilia/ibexa-blocks` 0.11 refuses them (`Unrecognized option`). Add `consent_text` and `consent_version`: they are what is kept as the proof of consent from now on.
4. **Route names**: `api_subscribe`, `subscription_confirm`, `subscription_unsubscribe` and `subscription_unsubscribe_confirmed` no longer exist; they are `masilia_ibexa_newsletter_subscribe`, `…_confirm`, `…_unsubscribe` and `…_unsubscribe_confirmed` (same URLs). Use the new names in your templates (`path('masilia_ibexa_newsletter_subscribe')`).
5. **Code**: `Masilia\Contracts\IbexaBlocks\Subscribers` is `Masilia\Contracts\IbexaNewsletter\Subscribers`.
6. **The admin page and the campaigns** need `masilia/ibexa-admin-kit` `^0.2`, the admin routes (`routing_admin.yaml`), the policies of the module `masilia_newsletter` given to a role, and `php bin/console ibexa:encore:compile`: see the README.

## Things to know

- The list of a siteaccess can now be chosen in the admin (table `masilia_newsletter_list_site`, migration `Version20261204000000`). Nothing changes until you do: the `list_id` setting answers for every siteaccess that has no link.

- The policies of the module `masilia_newsletter` can now carry the limitation SiteAccess. Existing roles have none, so nothing changes until you add one.

- There is no `base_url` setting: the links of a campaign mail are on the site of the campaign, resolved from its siteaccess.

- A subscriber who is **refused** (an address that bounced for good or complained) is never written to again, and a visitor who tries it is not told. Nothing is lost by this; the status is read, not stored.
- Erasing a person (the delete button, `masilia:newsletter:erase-subscriber`) removes them, their proofs of consent, their lines in the campaigns and their events, and leaves one trace with no personal data (the list, the date, the way). It cannot be undone.
- Changing `kernel.secret` stops the tracking links of mails already sent.
