# Changelog

All notable changes to `masilia/ibexa-newsletter` are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Changed
- The React sources of the admin page are organised by feature (`features/{subscribers,campaigns,lists}`) with `api/`, `hooks/`, `i18n/`, `lib/` (pure logic, one file and one test file per domain), `types/` (per domain) and `styles/` (one partial per part of the page). Internal only: nothing changes for a project.
- Admin, campaigns list: the secondary actions (send a test, schedule, take back the date, report, cancel, delete) are in a three-dots menu with an icon each, in front of the edit, preview and send buttons; send has the `send` icon. Switching tabs no longer loads the data again (the panels stay mounted). The page no longer sits in the admin's list container. Requires `masilia/ibexa-admin-kit` `^0.2.4`.
- The templates of the package (the campaign mail and the unsubscribe page) are in its `standard` theme (`Resources/views/themes/standard/emails/…`) and are always found through the design engine (`@ibexadesign/…`), as Ibexa's own are: a design overrides them by writing the same path in its theme. The unsubscribe confirmation page is `emails/unsubscribe_confirm.html.twig` (it was `@MasiliaIbexaNewsletter/unsubscribe.html.twig`; a theme that already wrote `emails/unsubscribe_confirm.html.twig` keeps working). Nothing to change unless a project referred to `@MasiliaIbexaNewsletter/…` templates by name.

### Fixed
- The site name and the sender of a campaign mail were those of the admin the person worked in, not of the campaign's site (the resolver of the registry of sites does not follow a change of scope). The settings are now asked for the siteaccess being served by name.
- Removing a site from the list its settings name (`list_id`, usually `default`) looked saved and changed nothing, because a site with no link falls back to that list. It is now refused with a message ("give it to another list instead"); moving a site is done by choosing it in the list that should have it.

### Added
- Rights by siteaccess: every function of the module `masilia_newsletter` accepts the Ibexa limitation "SiteAccess". A limited role sees and changes the campaigns of its sites and the lists they have (subscribers, import, export, erasure, numbers, sending), refused with a 403 elsewhere, in the pages, the API and the assistant. A role with no limitation does what it did.

### Added
- The list of a siteaccess can be linked in the database (table `masilia_newsletter_list_site`, migration `Version20261204000000`): it comes before the `list_id` setting, which stays the answer for a siteaccess that has no link. The subscribe form and the campaigns follow it.

### Added
- The sites of a list are edited in the admin: the list dialog has a "Sites" picker (each siteaccess under its site, from the registry of `masilia/ibexa-sites` when installed), `PUT /lists/{identifier}/sites`, and `GET /lists` gives the catalog of sites. A siteaccess has one list: giving it to a list takes it from the one it had. A limited role may only move the sites it covers, onto lists it covers.

### Added
- A **Site** filter on the subscribers (and their export, `?site=`), the campaigns and the lists; the campaigns table has a Site column. A filter narrows what the role covers, it never widens it.

### Changed
- A campaign is a campaign of a **site**: it goes to the list of its siteaccess (the `list_id` setting of that siteaccess), the form chooses the site and shows the list, and another list is refused. The lists tab shows which sites have each list; the fallback (default) siteaccess is not offered as a site.
- No `base_url` setting any more: the links of a campaign (the unsubscribe link, the tracking, the contents' images and fallback links) are on the site of the campaign's siteaccess, with the host and prefix that Ibexa resolves for it (the router's `siteaccess` parameter), from the admin and from a worker alike.

### Fixed
- The link of a content in a campaign is now on the site that shows it (its host and prefix, resolved by Ibexa's own siteaccess resolver for the location), the campaign's own site when that one shows it. It was built on the campaign's site, which 404s for a content of another site.

### Added
- Capabilities for the assistant of `masilia/ibexa-ai`: `newsletter.lists.list`, `newsletter.subscribers.count`, `newsletter.campaign.draft`, `.preview`, `.test_send`, `.send` (destructive tier; the card says how many people, and a stale number is refused) and `.report`, each behind the policy it needs; the skill that tells the assistant how to use them; and a selftest scenario that sends nothing.
- The dashboard: the numbers of a campaign (mails, bounces, complaints, departures, and, when measured, openings, clicks and the links followed, with rates of the mails sent) in its report, with a CSV export; the growth of a list day by day over 7 to 365 days. API `GET /campaigns/{id}/stats[.csv]` and `GET /lists/{identifier}/stats`.
- Measuring (off by default, a switch on the site **and** on the campaign): openings by a pixel and clicks by a signed redirect (a forged link is a 404, only http(s) is followed); the link that unsubscribes is never rewritten; leaving from a campaign mail is counted for that campaign. New table `masilia_newsletter_event` and column `track` (migration `Version20261203000000`); erasing a subscriber erases their events.
- Deliverability: the webhook `/newsletter/webhook/{generic,postmark,mailgun,brevo}` (off until `deliverability.webhook_secret` is set; each call proven by a signature or the shared secret). A hard bounce or a complaint refuses the address in every list and skips what waits for it; "soft" bounces are counted and refuse after `soft_bounce_limit` in `soft_bounce_days`. Adapters implement `WebhookAdapter` and are found by autoconfiguration.
- The **Campaigns** tab of Admin > Newsletter (only for who has the policy `send`): list with progress, form (contents picked with the content browser, ordered), preview in a sandboxed frame with the text version, test send, schedule, send with the confirmation of the number of people (and the name of the campaign for a big list), report with the failures and a retry, cancel, delete. English and French.
- The API of the campaigns (`/api/masilia/newsletter/campaigns`, policy `send`): make, edit, delete, preview, test send, schedule, send (with the number of people the person saw, and the name of the campaign typed for a big list), cancel, retry, report. The bundle now publishes its translation domain to the scripts of the admin and declares the content browser configuration `masilia_newsletter_content` itself: a host no longer needs to add either.
- Sending a campaign: `CampaignSender` and the messages `SendCampaign` and `SendBatch` (Symfony Messenger; handled at once, with a warning in the log, when no transport is routed), batches at a set pace, each mail claimed before it is written (a mail is never written twice), skipped for whoever left meanwhile, failures kept with their reason and tried again by `retry`, cancellation, a test send to 1 to 5 addresses, `List-Unsubscribe` and one-click headers. Commands `masilia:newsletter:send`, `masilia:newsletter:send-due` and `masilia:newsletter:cancel`. Configuration node `sending` (`batch_size`, `messages_per_minute`, `max_attempts`, `confirm_above`).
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
