---
name: masilia-ibexa-newsletter
description: Install, configure, operate and debug the newsletter of an Ibexa 5 site with masilia/ibexa-newsletter (subscribe form with double opt-in and proof of consent, subscribers and lists, CSV import/export, GDPR access/erasure/purge, campaigns made of Ibexa contents sent through Symfony Messenger, scheduling, openings/clicks tracking, bounce and complaint webhooks, Admin > Newsletter page, assistant capabilities newsletter.*). Use whenever the user talks about the newsletter, subscribers, mailing lists, a campaign or mass mailing, unsubscribe links, bounces, `masilia:newsletter:*` commands, the policy module masilia_newsletter, or masilia/ibexa-newsletter, even without the package name; also when moving the newsletter out of masilia/ibexa-blocks.
---

# masilia/ibexa-newsletter

Subscribers confirm by e-mail (double opt-in), each with a proof of consent (date, anonymised IP, the text they were told, its version). A **list** is the `list_id` that sites give (sites with the same one share their subscribers). A **campaign** is a mail made of a subject, an introduction (plain text), Ibexa contents in order, a list and the siteaccess whose sender and design are used; it goes out through Symfony Messenger, never twice to one person.

## Install
`composer require masilia/ibexa-newsletter`; enable `MasiliaIbexaNewsletterBundle`; import `…/routing.yaml` (public) and `…/routing_admin.yaml` (admin page + API); `doctrine:migrations:migrate`; `cache:clear`; `bazinga:js-translation:dump public/assets --merge-domains`; `ibexa:encore:compile`; give roles the policies of the module `masilia_newsletter`: `view_subscribers`, `manage_subscribers`, `export_subscribers`, `send` (personal data and writing to people: give with care). Needs `masilia/ibexa-admin-kit` `^0.2` for the page. Inside DDEV prefix with `ddev exec`. A full `doctrine:migrations:migrate` also runs other packages' pending migrations: use `doctrine:migrations:execute --up '<class>'` to run only these.

## Configure (`masilia_ibexa_newsletter`)
- `system.<scope>`: `enabled`, `from_address` (the address of the site in the registry of `masilia/ibexa-sites` comes first), `subject`, `list_name`, `list_id`, `consent_text`, `consent_version`, `summary_fields`, `image_fields`, `image_variation`, `tracking` (off), `rate_limit.subscribe`, `mail_tokens.*` (`primary`, `primary_contrast`, `text`, `muted`, `background`, `surface`, `link`, `font_family`, `radius`, `logo_url`: the look of the mails, pages and window of the site). No setting names a template.
- `sending`: `batch_size`, `messages_per_minute`, `max_attempts`, `confirm_above` (a list bigger than this needs the campaign name typed to send). `deliverability`: `webhook_secret` (empty = webhook off), `soft_bounce_limit`, `soft_bounce_days`.
- Old `masilia_ibexa_blocks.*newsletter*` settings (and the old route names) are not read or kept any more: they must be moved to `masilia_ibexa_newsletter` (`masilia/ibexa-blocks` 0.11 refuses them).

## Everyday work
- Admin > **Newsletter**: tabs Subscribers (search, filter, edit, move, ask to confirm again, erase, download one person's data, CSV import with a preview and an attestation of consent, CSV export), Campaigns (needs `send`), Lists (counts, growth by day).
- Campaigns: draft → **preview** → **test** (1 to 5 addresses) → schedule or **send** (the dialog shows the number of people; a stale number is refused). Report: sent, failed, bounced, complaints, left, and opens/clicks when measured; failed mails can be tried again. Commands: `masilia:newsletter:send <id> [--inline] [--yes]`, `…:send-due` (cron), `…:cancel <id>`.
- Without a Messenger transport routed for `Campaign\Message\SendCampaign` and `SendBatch` the campaign is sent inside the process that starts it (the log says so); route them to a transport and run `messenger:consume`.
- GDPR: `masilia:newsletter:export-subscriber <email>`, `…:erase-subscriber <email> [--force]`, `…:purge-pending --days=30 [--list] [--dry-run]` (cron).
- Assistant (needs `masilia/ibexa-ai`): `newsletter.lists.list`, `.subscribers.count`, `.subscribers.list` (personal data, admins only), `.campaign.draft|preview|test_send|send|report`. `send` is the destructive tier and the card says how many people; the assistant must preview first and send only on an explicit go-ahead.

## Rules
- A list belongs to sites; a campaign to one siteaccess of a site. The list of a siteaccess is chosen in Lists > the list > Sites (kept in the database, before the `list_id` setting); a siteaccess has one list. The Site filter narrows subscribers, campaigns and lists.
- Rights are by siteaccess: each function of `masilia_newsletter` takes the limitation SiteAccess; a limited role covers those sites' campaigns and their lists (the `list_id` of each site), 403 elsewhere; making a list needs no limitation. Commands are not limited.
- Templates are at fixed paths; the package's own are in its `standard` theme (design engine): `emails/newsletter/campaign.html.twig` (+ `campaign.txt.twig`), `emails/subscription_confirmation.html.twig`, `emails/subscription_status.html.twig`, `emails/unsubscribe_confirm.html.twig`, `modals/subscribe-popup.twig`. To change the colours of a site, set its `mail_tokens`; to replace a template, write the same path under `templates/themes/<design>/`. A campaign has no template of its own. The subscribe window is a plain `<dialog>` with its own script and CSS, opened by `[data-masilia-newsletter-open]`, included by the design's `modals` block. Contents are given ready (`items`: title, summary, image, url, content): views of the site are not rendered (a worker has no request).
- Tracking needs both the site setting `tracking: true` (say it only if the consent text tells the people) and the campaign's box; previews and tests are never counted. The unsubscribe link is never rewritten.
- A refused address (hard bounce, complaint, or too many soft bounces) is never written to again, in any list.
- Code reads subscribers through `Masilia\Contracts\IbexaNewsletter\Subscribers`, never the table.

## Troubleshooting
- A campaign links to the wrong host or without `/fr`: the links come from the siteaccess of the campaign (Ibexa resolves its host and prefix); check that siteaccess is the right one and that it is matched by a host (Map\Host or the registry of sites).
- "has no address to write from": set `from_address` for the campaign's siteaccess.
- The page is empty or old: rebuild (`ibexa:encore:compile`) and hard-reload the admin; the translation dump must include the domain `masilia_ibexa_newsletter`.
- No bounces arrive: `deliverability.webhook_secret` is empty (the webhook answers 404) or the provider's address/token is wrong (401).
- Tracking links stopped working after a deploy: `kernel.secret` changed.
- Mails look wrong in a client: the default template is plain on purpose; change the `mail_tokens` of the site, or override the template in the theme.
Never type the user's passwords or API keys on their behalf.
