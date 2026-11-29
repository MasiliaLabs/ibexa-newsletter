# Changelog

All notable changes to `masilia/ibexa-newsletter` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- The rendering of a campaign (`CampaignRenderer`): the mail is made in the scope of the siteaccess that the campaign names (its sender, design and languages, through Ibexa's own scope-change events), from a template that a theme can override as `emails/newsletter/campaign.html.twig` (the package brings a plain default), with a text version (`campaign.txt.twig` next to it, else made of the HTML). The template gets the contents made ready (title, summary, image, absolute link, and the Ibexa content itself) and a personal unsubscribe link. Contents that are unpublished, hidden or gone are left out. Settings: `base_url` (where links start from: a worker has no request), `summary_fields`, `image_fields`, `image_variation`.
- The model of the campaigns: `masilia_newsletter_campaign` (name, subject, preheader, list, siteaccess, template, introduction, contents, and its life: draft, scheduled, sending, sent, cancelled, with the changes that each state allows) and `masilia_newsletter_delivery` (the mail to each person; the pair campaign + person is unique, which is what makes a campaign go out once to each). A delivery holds no address; erasing a subscriber erases their lines. New idempotent migration `Version20261202000000`.
- GDPR: the right of access (a download button on each person; `masilia:newsletter:export-subscriber <email>`), the right to erasure (the delete button now erases, with the proofs of consent, and leaves a trace without personal data in the new table `masilia_newsletter_erasure`; `masilia:newsletter:erase-subscriber <email>`), and the storage limitation (`masilia:newsletter:purge-pending --days=N [--list] [--dry-run]`). New API route `GET /subscribers/{id}/data` (policy `export_subscribers`). New idempotent migration `Version20261201000000`.
- The page **Admin > Newsletter** (React, on `masilia/ibexa-admin-kit`; English and French): the subscribers (filters, pages, edit, ask again to confirm, delete with a confirmation, CSV import with a preview and an attestation of consent, CSV export) and the lists (counts, make, rename, delete when empty). Route `masilia.ibexa_newsletter.list`, in `routing_admin.yaml`; Encore entries `masilia-newsletter-react`. The texts are in the domain `masilia_ibexa_newsletter`: add it to `bazinga_js_translation.active_domains`.
- Requires `masilia/ibexa-admin-kit` `^0.2` and `knplabs/knp-menu`.
- The API of the admin, under `/api/masilia/newsletter` (routes in `routing_admin.yaml`, for the admin siteaccesses): the lists (make, rename, delete when empty), the subscribers (search by list, status and text, with pages; rename; move to a list; ask again to confirm; delete with their proofs of consent), the CSV import (a preview of what the file holds before anything is written; invalid lines with their number, duplicates counted) and export (streamed; no cell can run as a formula in a spreadsheet). A write needs the CSRF token of the admin.
- The Ibexa policies of the module `masilia_newsletter`: `view_subscribers`, `manage_subscribers`, `export_subscribers` and `send`, labelled in English and French.
- Requires `ibexa/admin-ui` and `symfony/security-csrf`.
- The status of a subscriber (pending, confirmed, unsubscribed, rejected), read from what they did, with the date they left (`unsubscribed_at`), the date an address was refused (`rejected_at`) and how they came (`source`). A rejected address is never written to again, and the visitor who tries it is not told.
- The lists (`masilia_newsletter_list`): the identifier is the `list_id` of the sites; the list is made the first time somebody subscribes to it, and the ones that the subscribers already name are made by the migration.
- The proof of consent (`masilia_newsletter_consent`): date, address of the visitor made too coarse to point at a person, the text they were told (`consent_text`) and its version (`consent_version`), and the source. The subscribers that exist get a proof of the date they consented, marked `legacy`. Nothing is dropped by a rollback.

## [0.1.0] - 2026-11-30

### Added
- The package, first release: the newsletter of `masilia/ibexa-blocks` as a package of its own. Next: the admin of the subscribers, the campaigns, their sending, the statistics and more capabilities of the assistant.
- The newsletter of `masilia/ibexa-blocks`, moved here without any change of behaviour: subscribing with a confirmation by e-mail (double opt-in), the links of the mails, unsubscribing (a GET only asks; the POST of its page changes), lists by `list_id`, the rate limit of the subscription, `Contracts\IbexaNewsletter\Subscribers`.
- Settings per site in their own namespace, `masilia_ibexa_newsletter.system.<scope>.*`. The old `masilia_ibexa_blocks.newsletter.*`, `rate_limit.subscribe` and `forms.from_address` are still read, with a deprecation notice that says where to move them.
- Routes `masilia_ibexa_newsletter_*`; the names that they had in `masilia/ibexa-blocks` are deprecated aliases with the same URLs.
- The capability `newsletter.subscribers.list` of the assistant (it was in `masilia/ibexa-ai-craft`): the number of subscribers and the latest, with their list. Personal data: an administrator only, risk tier "access". Loaded only when `masilia/ibexa-ai` is installed, with a skill that tells the assistant what it can do with the newsletter.
- The migrations create `app_subscriber` only when it does not exist and make `(email, list_id)` unique: a project that has the table from `masilia/ibexa-blocks` keeps it and its rows.

[Unreleased]: https://github.com/MasiliaLabs/ibexa-newsletter/compare/0.1.0...HEAD
[0.1.0]: https://github.com/MasiliaLabs/ibexa-newsletter/releases/tag/0.1.0
