# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this package
follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.8.4] — 2026-12-23

### Fixed

- Every grant event promises a committed row. When the caller wrote inside its own transaction, the event went out before the commit: a job queued by a listener could look for a grant that was not there yet, and a rollback left an announced grant nobody had. The events now wait for the outer commit. A listener that fails then is reported as `ListenerFailed`, and the remaining events still go out. Without a surrounding transaction nothing changes.

### Upgrading

- No migration, no new config key. A listener that has to run inside your own transaction no longer does.

## [1.8.3] — 2026-11-30

### Changed

- A failure while the automation triggers or the webhook manager triggers are registered is now reported through `report()` as a `ListenerFailed`, naming the trigger, instead of a `Log::warning`.

### Upgrading

- No migration, no new config key. Registration failures now reach the exception handler instead of the log only. The Control Panel bundle is unchanged.

## [1.8.2] — 2026-11-18

### Fixed

- A throwing `UsageConsumed` or `LimitReached` listener no longer costs the caller the receipt: both dispatches are caught and reported, and the receipt of a committed booking is always handed back, so it can be released.
- The scheduled pass, `claimPending()` and `revoke()` released their claim wrongly when a listener threw: the transition stayed marked as announced for good and the batch ended. Each row is now caught on its own and the claim is released so the next run retries. `claimPending()` goes back to Pending and rethrows so a queue retry wins; `revoke()` keeps the revocation and reports. The bridges `report()` with trigger and ids instead of a bare warning.
- `renew()` keeps a lifetime grant (no `expires_at`) unlimited and leaves a pending grant alone; NULL sorts first explicitly, so the chosen row no longer depends on the database. `enterGracePeriod()` refuses a Pending row.

### Upgrading

- No migration, no new config key.

## [1.8.1] — 2026-11-16

### Fixed

- Granting on a user page after a revocation no longer does nothing silently. The row of a revoked grant offers "Restore access" in its menu (with the grant permission), and a manual grant that lands on a revoked grant answers 409 with `saved: false`, `revoked: true` and a `restore_url`, so neither the user section nor the "create grant" form reads it as a success (the section shows a hint). A failed restore has its own message. `grant()` itself still leaves a revoked grant revoked, so a retried webhook cannot undo a refund.
- Control Panel: the entitlement detail pages (show, revoke, restore) show the setup screen when the addon's tables are missing, instead of a query error (HTTP 500).

### Upgrading

- Requires statamic-brand-context 1.27 or newer. No migration, no new config key.

## [1.8.0] — 2026-10-21

### Added

- Person source for the funnel map's dry run (`entitlements`, via statamic-brand-context): the access a person holds now, from her e-mail and her Statamic user. Read only; only grants that give access now are offered; nothing is written or logged. Without person sources in brand-context nothing is registered.

## [1.7.0] — 2026-10-17

### Changed

- Settings: the addon now declares `settingsNavParent()` (`[section, name]` of its own Control Panel navigation entry). With statamic-brand-context 1.16 or newer its settings show as the sub-item "Einstellungen" under that entry; addons without a navigation of their own share one "Addon-Suite" page under Settings. Older brand-context versions ignore the method and keep the previous layout.

### Upgrading

- No migration, no new config key.

## [1.6.0] — 2026-10-04

Picking instead of typing. Granting no longer asks for slugs and IDs from memory.

### Added

- **Product catalogue.** `Entitlements::registerProducts()` (a closure, an array, an object with
  `grantableProducts()`, or the container tag `entitlements.product-catalog`) lets another addon
  announce grantable products as `slug => label` or `slug => ['label' => …, 'group' => …]`. Read
  when a form asks, never at boot; a failing source is logged and skipped. Names only, never a
  whitelist: an unregistered slug still writes, resolves and grants. `Entitlements::grantableProducts()`
  reads it. statamic-products registers its accesses from its next release.
- **Grant form picks the person.** "Granted to" is a person by default, chosen through core's
  `users` search by name or email; the reference is derived by the bound `SubjectResolver`, as
  `Entitlements::grant($user, …)` does. Type and ID stay available for every other subject.
- **Product pickers.** With a catalogue, the product in the grant form, in "new limits" and in
  the user section is a searchable select offering catalogue entries only, by name. Slugs already
  granted that no source knows are not offered; they stay visible, flagged, on the grant and in the
  user section. The server still accepts any slug, so integrations posting one keep working.
  Without any catalogue every product field stays free text.
- **People by name.** Where the subject is a Statamic user, the listing, the grant and the
  revocation form show her name (with email, linked to her user page); the key stays as a side
  note. Other subject types keep the `SubjectResolver` label. The listing search also matches a
  person's name and email and a product's catalogue name. `?subject=type:id` filters the listing to
  one subject; the user section's "all grants" link uses it.
- **"Zugänge" section for user pages.** The fieldtype `user_entitlements` lists a user's grants
  (name, state, source, from, until, link to the grant), grants an access from a stack (picker,
  optional start and end) and revokes with a mandatory reason. It posts to the manual grant and
  the revocation, so it writes exactly what Users > Entitlements writes (source `manual`, actor)
  and is gated by the same permissions. It stores nothing on the user. New read route
  `entitlements.user` (`view entitlements`).
- Grant detail, listing and limits show the product name next to the slug; the grant detail and
  the user section flag a slug no catalogue source knows.

### Changed

- German Control Panel: the screens are called "Vergaben" (were "Berechtigungen", which clashed with
  core's roles screen under the same section); permission labels follow. One set of terms
  throughout: a grant is a "Vergabe", what is granted a "Zugang", granting is "Zugang
  freischalten", revoking "Zugang entziehen". English is unchanged.
- The revocation is its own page (`entitlements::Entitlements/Revoke`) instead of core's
  PublishForm, whose button can only say "Save"; its button reads "Revoke access". Same route,
  same validation, same permission.
- Revoked grants in the user section show when they were revoked instead of an empty "until".
- The grant detail page and the user section show dates in the viewer's locale and timezone, as
  core does; the UTC stamp is the tooltip on the detail page.
- The manual grant accepts `subject_kind` (`user`, `other`) and `subject_user`. A request without
  `subject_kind` that sends `subject_type` is treated as `other`, so existing integrations keep
  working unchanged.

## [1.5.0] — 2026-09-25

### Notes

- `consume()` and `release()` are new in this release; no released API changes. `consume()`
  returns `?UsageReceipt`: check with `! consume(...)` or `=== null`. Code written against the
  development branch, where it briefly returned `bool`, must drop `=== false` / `=== true`.

### Added

- **Limits.** Products carry limits (`key => number|null`), set in the Control Panel
  (`Entitlements → Limits`), with `Entitlements::setLimits()` or in `entitlements.limits.products`.
  Two kinds: usage per `month`/`year`, counted here (`consume()`, `release()`, `resetUsage()`), and
  stock the app counts (`withinLimit()`). `limit()`, `remaining()`, `quota()`, `quotasFor()` read them.
  Highest value over every grant that gives access; usage counts at the subject holding the grant.
  Bookings are atomic (conditional UPDATE, `insertOrIgnore` against a unique index), raced for real
  on MySQL and Postgres in CI. New tables `entitlement_limits` and `entitlement_usages`.
- **Further subjects.** `Entitlements::extendSubjects()` and `Contracts\SubjectExpander` (or the tag
  `entitlements.subject-expanders`): a team's grants count for its members in `decide()`, `allows()`,
  `activeProductSlugsFor()` and every limit. Never in `forSubject()` or writes.
- Events `LimitReached`, `UsageConsumed`, `UsageReset`; `entitlements:announce` also announces
  periods that ended.
- Webhook Manager: all eight events are triggers (`entitlements.*`). Automations: the three limit
  events are triggers.
- "Limit reached" mail as an email-templates template (`entitlements-limit-reached`), off by default,
  switched on per brand in the settings. `Entitlements::mailRecipientsUsing()`.
- Settings: `limits.fallback_product`, `limits.period_anchor`, `mail.limit_reached.enabled`,
  `mail.limit_reached.template`.
- Control Panel: limits per product, the subject's limits on a grant with a reset, and a wiring page.
  New permission `manage entitlements limits`.
- A Statamic user (file or Eloquent repository) is accepted as a subject.
- `consume()` returns a `UsageReceipt` (null when refused); `release(..., receipt:)` gives a booking
  back into its own period and holder, up to what was booked. The server keeps every receipt
  (table `entitlement_usage_receipts`) and checks a release against that copy only: the id is the
  one thing read from what the caller presents; the brand must be the current one, the key the one
  asked about, the holder the subject or one it acts for. `resetUsage()` closes the open receipts
  of the counter it resets, in the same transaction. Claim and deduction in one transaction,
  never below zero. Without a receipt a release stays in the current period and logs when it finds
  nothing.
- Fallback product per subject type (`limits.fallback_products`) and `Entitlements::fallbackUsing()`.
- `-1` in `limits.products` reads as unlimited; stored limits refuse it.
- Period anchor per key (`limits.keys.<key>.anchor`).
- Several teams at equal height resolve to the smallest subject key; `withinLimit()` records a
  count only for the holder itself.

### Fixed

- `manual.subject_types` steht nicht mehr auf der Einstellungsseite der Suite. Der Wert darf
  eine flache Liste **oder** eine Zuordnung `Typ => Beschriftung` sein (`Blueprints` liest
  beide); die Einstellungs-Schicht kennt keinen Typ fuer eine Zuordnung, und als `list`
  deklariert reichte er auf einer Site mit Zuordnung ein Objekt an die Oberflaeche — das
  `join()` dort starb und nahm die Einstellungsseite **aller** Addons mit. Zuordnungen bleiben
  in `config/`, so entschieden am 07.09.2026. Wer den Wert bisher ueber das Control Panel
  gespeichert hatte, traegt ihn in `config/entitlements.php` nach: eine Zeile aus einer
  aelteren Version wird nicht mehr angewandt.

## [1.4.0] — 2026-09-08

### Fixed

- `/cp/entitlements` answered HTTP 500 on an install whose migrations had never run. It now
  shows an empty state naming the missing table and what to run, and writes the reason to the
  log. The JSON branch the listing fetches is covered by the same check.
- A test pinned the grace period to a fixed calendar date and compared it against `now()`, so it
  turned red on 08.09.2026 without anything changing. It works in relative dates now, like the
  rest of the suite.

## [1.3.0] — 2026-09-07

### New: three values in the Control Panel

Under **Settings → Addon Settings** there is a section for this addon, with two groups:

- **Control Panel:** the rows per listing page, and the permitted subject types. If anything is
  entered for the types, the manual grant form offers only those; empty means free text, and a
  typo then creates a grant that belongs to nobody and only surfaces once somebody complains.
- **Neighbouring addons:** whether the four figures are reported to Insights. Off means they do
  not appear there at all — which is something other than a zero.

Only the deviation is stored, everything else still follows `config/entitlements.php`.

Not on the page, and the group texts say so: `cp.enabled` is read while the routes are
registered and while the navigation is built. `bridges.activity` is worse than merely late,
because the bridge remembers in a static property that it has attached; a later "off" does not
detach the listeners again. `sources` is a mapping from handle to display name and is not a
whitelist either: a source that is not listed writes and grants just the same, it only shows its
raw handle. And `manual.source` is the value in the `source` column of every row written by
hand — changing it separates the new rows from the existing ones without changing anything about
those.

**New permission `manage entitlements settings`.** Nobody holds it at first, and until it is
assigned to a role the section stays invisible. The three existing permissions are unchanged.

**Requires `goldnead/statamic-brand-context` 1.13 or later.** Older versions show the page but
do not apply its values reliably: on an installation with a single brand the settings of the
addons registered last did not reach the config at all, and up to 1.12 a second save of the same
section deleted the first save's override without a message. If you set values before the
update, check afterwards whether they are still there.

## [1.2.1] — 2026-09-03

### Fixed: revocation moved into the header menu, and an icon that did not exist

`book-open-cover` is not a name in the set, so it rendered an empty box (it is
`content-book-open`). Revocation stays a link to the form — the reason is mandatory and has no
room in a dialog — but it now sits in the `…` menu instead of being a red button in the header.
Core uses `danger` in exactly one place, the confirm button inside a modal.

### Fixed: the last second of a period is inside the "active" figure

The three event figures compare their window half-open — `< midnight` rather than
`<= 23:59:59.999999` — because a query binding formats a date as `Y-m-d H:i:s` and drops the
fraction. `Active` could not inherit that: a stock is asked *of an instant*, so it writes its own
comparisons, and they were the inclusive kind.

Two consequences, both silent and both only on engines that keep the fraction. A grant that began at
23:59:59.500 on the closing day was counted by "granted" and missing from "active", on the same
screen for the same period. And a grant whose `expires_at` or `revoked_at` fell in that same
fraction was counted as gone by "expired"/"revoked" and still live by "active".

The running balance had the third half of it: `whereBetween` is inclusive at the far end, so an
arrival or a departure in the final second landed in no bucket at all and the chart disagreed with
its own headline.

## [1.2.0] — 2026-08-29

### Added: this addon's figures appear in Insights

From 1.1.0 `statamic-insights` is no longer a revenue report but the family's reporting layer: an
addon registers what it can count and gets the period, the comparison against the period before,
the chart, the breakdowns and two finished screens in return.

The coupling is optional in **both** directions. Without Insights nothing here is missing; without
this addon only its own group is missing over there. `suggest`, never `require`.

Every figure follows the contract's house rules: **null is not zero** (a rate with no denominator
has no answer and does not print 0 %), `available()` decides existence and never the data, gaps in
a series are filled by Insights rather than by the metric, and a filter a metric does not
understand is ignored rather than fatal.

Four figures: granted, revoked, expired, active. The active one is a stock and is therefore asked of
an instant rather than of a window.

Two things found here went back upstream. This package writes its timestamps in UTC unconditionally,
which had the clamp on "now" reading the wrong clock — one `zone()` now, instead of a restated
`untilNow()`. And the test that used to hold that the figures do **not** stop at a brand boundary is
reversed: a tile counting four brands beside one counting a single brand is a data leak between
customers, not a feature.

### Fixed: a figure counts the current brand only

While the family was being wired up this question got four different answers, and side by side on
one screen that is worse than none: one tile showed three other brands' turnover while its
neighbour filtered correctly. The rule now lives once, in `TableMetric::brandScoped()`, transcribed
from `BrandScope::apply()`; this package only names the column, and the figure, the chart and every
breakdown narrow together.

With no brand selected the tile reads **0 and stays**. A reader can make sense of a zero; a tile
that is not there he cannot notice.

## [1.1.1] — 2026-08-26

### Fixed

- **The listing now asks the host's `SubjectResolver`.** The detail view always did; the listing
  did not, so a host that had gone to the trouble of binding a resolver still read
  `App\Models\User:4` on the one screen people actually scan. The resolver worked. Nothing asked
  it.

  Found by opening the screen, and it is the failure mode this package's own suite could not see:
  with the shipped `MorphSubjectResolver` both paths return the same raw key, so the listing looked
  correct in every test that never bound one. The new test binds one, which is the only way the
  difference exists at all.

  The row now carries both `subject` (the resolved label, falling back to the key as
  `subjectLabel()` always has) and `subject_key` (the raw key). The listing prints the key beside
  the name only when it adds something: a name is a display, not an identity, and two members can
  share one.

## [1.1.0] — 2026-08-25

### Added

- **`renew()`** — push an existing grant's window forward. A subscription that renews every month
  must not create a grant every month, and `grant()` refuses to widen an existing window on purpose
  ("a retry is not a renewal"). That rule is right, and it left a gap: a billing cycle calling
  `grant()` either did nothing or wrote a second row, so a year of a membership was twelve rows and
  "does this person have access" became an aggregation.

  Deliberately narrow. It never shortens — a late webhook carries an old date and the time was paid
  for. It lifts a grace period, because payment is exactly what that period was waiting for. It
  refuses a revoked grant, because access taken away deliberately is not restored by a charge; that
  is what `restore()` is for and it is a decision somebody makes. And it returns `null` when there is
  nothing to renew, so the caller can fall back to `grant()` for a first payment.

- **`EntitlementRenewed`**, and not a second `EntitlementGranted`: the subject had access before and
  has it after, so a listener that welcomes people would otherwise greet the same person every month.
  Carries the window it replaces, because an audit asks "until when did they have it before" and the
  row no longer answers.

## [1.0.2] — 2026-08-25

### Fixed

- **A grant without an expiry date showed the word " UTC" in the listing.** `$date?->format(...).'
  UTC'` looks right and is not: the nullsafe operator short-circuits only the call, so a null date
  still concatenated. The detail panel filtered that string back out afterwards — a workaround that
  hid the bug rather than fixing it — while the listing printed it at the reader.

  Both now go through one method that returns null for a missing date. Found by installing this
  addon next to its twenty siblings in a demo and looking at the screen.

## [1.0.1] — 2026-08-05

### Fixed

- The breakpoint-less single-column grid utility is no longer used on the detail screen. Every
  addon in this family ships its own Tailwind build and all of them land in the same
  `addon-utilities` layer; media queries add no specificity, so that bare rule from whichever
  addon stylesheet loads last won against this screen's `lg:` variant and pinned the grid to one
  column at every width. Invisible when this addon is checked alone, visible as soon as two
  addons of the family are installed together. A grid falls back to one column on its own, and
  the overflow guard the utility's `minmax(0,1fr)` track provided is now explicit on the panels.

## [1.0.0] — 2026-08-03

### Added

- Grants with a polymorphic subject, product slug, source, source reference, window, grace period
  and revocation, brand-scoped from the first migration.
- One state machine — `Pending`, `Scheduled`, `Active`, `GracePeriod`, `Expired`, `Revoked` —
  resolved in exactly one place, with a query projection pinned to it by an exhaustive test.
- `Scheduled` as a state of its own, replacing the extracted system's habit of reporting a
  not-yet-started grant as expired on the customer's own account screen.
- Real revocation: `revoke()` with a mandatory reason, `restore()` as a separate decision, both read
  by the resolver.
- Idempotency enforced by a unique index over `(subject_type, subject_id, product_slug, source,
  source_ref, brand_id)`, present in the table's first migration, with `source_ref` NOT NULL so the
  constraint also binds grants with no external reference.
- Atomic `claimPending()` for exactly-once confirm-first delivery.
- Four events — `EntitlementGranted`, `EntitlementPending`, `EntitlementRevoked`,
  `EntitlementExpired` — each fired once per transition. The package itself sends nothing.
- `entitlements:announce`, the scheduled pass for the two transitions the clock causes.
- Control Panel: listing with state/source/product filters, detail screen with timeline, manual grant
  form, revocation form with a required reason, and three separate permissions.
- Extension points: `SubjectResolver`, `PackageResolver`, and a source display registry.
- Optional `statamic-activity` bridge, attached by `class_exists` and never required.
