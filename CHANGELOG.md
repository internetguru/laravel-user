# Change Log
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](http://keepachangelog.com/)
and this project adheres to [Semantic Versioning](http://semver.org/).

## [Unreleased]

## [12.6.0] - 2027-01-01

_Stable release based on [12.6.0-rc.1]._

## [12.6.0-rc.1] - 2027-01-01

### Changed

- The notice about a sign-in that ended says only that you have been signed out on this device, without naming security reasons.

## [12.5.0] - 2027-01-01

_Stable release based on [12.5.0-rc.1]._

## [12.5.0-rc.1] - 2027-01-01

### Added

- The user detail lists the devices the account is signed in on, with buttons to sign out of this device and everywhere except this device. Requires running the migrations.
- Managers see the devices of accounts they may edit and can sign such an account out everywhere.

### Changed

- "Sign out" ends only the device it is used on; before, it signed the account out on every device. It fires `CurrentDeviceLogout` instead of `Logout`.
- The user detail is one card with side tabs, and "Identities" is called "Authentication". Styles come with `ig::user/user-detail`.
- Each browser gets an `ig_device` cookie that tells the devices apart, and the scheduler prunes devices unused for 400 days. The privacy page mentions the stored devices.
- The hints above the header have shorter titles: Fast sign-in, Install app and Signed out.
- Opening a user detail is its own `view` ability of `UserPolicy`, the same as `crud` by default, so an application can let more people open it without editing. An application whose policy does not extend the package's must add `view`.

## [12.4.0] - 2026-12-31

_Stable release based on [12.4.0-rc.1]._

## [12.4.0-rc.1] - 2026-12-31

### Changed

- While laravel-common blocks emails, signing in by a code, invitations and role requests say that no email was sent, and signing in stays on the email form.
- The hints to install the app and sign in have clearer titles and the default icon of hints.
- English texts spell "email" without a hyphen.
- Require laravel-common `^15.5`.

## [12.3.0] - 2026-12-31

_Stable release based on [12.3.0-rc.1]._

## [12.3.0-rc.1] - 2026-12-31

### Added

- `<x-ig-user::system-notice>` takes a `sysMessageLabel`, the short name of the system message, and further messages in `notices`.

### Changed

- `<x-ig-user::system-notice>` shows all messages that apply, sorted by severity, in laravel-common's `<x-ig::notice-bar>`: the most severe is open and the others are chips. The hints to link an identity, install the app and sign in show only when there is no other message; a required app is always asked for.
- The texts `layouts.identity-link`, `layouts.use-app`, `layouts.use-app-required` and `layouts.app-login` follow a name kept in the same key with `.label`. Reword them where an application overrides them.
- Require laravel-common `^15.4`.

## [12.2.0] - 2026-12-31

_Stable release based on [12.2.0-rc.1]._

## [12.2.0-rc.1] - 2026-12-31

### Changed

- In safe mode paused controls (registration, account edits, provider links, merging, invitations, requests and roles) stay in place, grayed out, and tell the reason in a tooltip.
- Signing in is remembered in safe mode too.
- The provider buttons no longer change on hover.
- In safe mode sign-in follows the score laravel-recaptchav3 asks of every form, at least 0.7.
- Require laravel-common `^15.2` and laravel-recaptchav3 `^1.12`.

### Fixed

- The line to invite above the user list is as wide as its card again; its email field was squeezed to a few letters.

## [12.1.0] - 2026-12-30

_Stable release based on [12.1.0-rc.1]._

## [12.1.0-rc.1] - 2026-12-30

### Added

- In laravel-common's safe mode no new accounts are opened, and account edits, invitations, role requests, merging and provider links are paused. Existing users still sign in, with reCAPTCHA at both steps and without being remembered.
- `User::newAccountRefusal()` tells why an email may not open an account.
- `PauseInSafeMode` middleware pauses a route in safe mode.

### Changed

- `<x-ig-user::system-notice>` shows read-only mode in laravel-common's `<x-ig::mode-info>`, next to the system message instead of in its place.
- The package asks `newAccountRefusal()` instead of `refusesNewAccount()`. An application that overrides `refusesNewAccount()` must override `newAccountRefusal()` instead.
- Require laravel-common `^15.1`, laravel-recaptchav3 `^1.11` and laravel-model-browser `^10.10`.

## [12.0.1] - 2026-12-30

### Changed

- A sign-in PIN is written as `IG-1234-5678` in the email and in the sign-in form.

## [12.0.0] - 2026-12-30

_Stable release based on [12.0.0-rc.1]._

## [12.0.0-rc.1] - 2026-12-30

### Changed

- **Breaking:** Requires laravel-model-browser 10.9 and laravel-common 15, which refuses requests over the throttle limits by default; follow its changelog when updating.
- Outside demo mode, the demo sign-in (`POST /login`) answers 404 instead of 400 and no longer logs "Invalid login.".

### Fixed

- An application that declares only some keys of a PIN throttle budget, such as its `mode`, keeps the defaults of the rest instead of getting an error.
- A `limit` of `0` in a declared PIN throttle budget turns the limit off, as `0` in its `AUTH_PIN_…_LIMIT` does, instead of refusing visitors.

### Security

- A sign-in PIN has 8 digits instead of 6, so it is 100 times harder to guess, and the email shows it as `IG-1234 5678`. Run the migration before serving traffic, or PIN emails fail on MySQL and PostgreSQL; it also expires PINs already sent. Also remove a `length` of your own from an overridden `pin-verify` view.
- Wrong PINs of all visitors are counted together, against guessing spread over many accounts and addresses. After `AUTH_PIN_FAILED_LIMIT` (30) in an hour, verifying a PIN also needs reCAPTCHA until the hour is over.
- PIN emails to all visitors are counted together too. After `AUTH_PIN_SENT_LIMIT` in an hour, the send form needs a higher reCAPTCHA score, and after `AUTH_PIN_SENT_NEW_LIMIT` to emails without an account, none can be opened by PIN until the hour is over; signing in to an existing account stays possible. Both default to three times `AUTH_PIN_EMAIL_LIMIT`, at least 30. Requires laravel-recaptchav3 1.10.

## [11.12.0] - 2026-12-30

_Stable release based on [11.12.0-rc.1]._

## [11.12.0-rc.1] - 2026-12-30

### Added

- The validation rule `PermanentEmail` refuses emails of services that give out temporary mailboxes, unless `AUTH_REFUSE_TEMPORARY_EMAILS` is `false`.

### Security

- A temporary email can no longer open an account, by PIN or through a provider; existing accounts and invited people are not affected. Set `AUTH_REFUSE_TEMPORARY_EMAILS=false` to allow it.
- The sign-in form refuses an email with a comment in it, such as `jan@(x)example.com`, which could hide its domain.

## [11.11.1] - 2026-12-30

### Removed

- `AUTH_PIN_LOOKUP_LIMIT_USER` with the limit for people signed in, who no longer reach the form.

### Security

- `/pin-login/send` and `/pin-login/verify` send who is signed in already to the homepage, as `/login` does, so reCAPTCHA can no longer be avoided there.

## [11.11.0] - 2026-12-30

_Stable release based on [11.11.0-rc.1]._

## [11.11.0-rc.1] - 2026-12-30

### Security

- One visitor can try at most 10 emails an hour in the sign-in form (`AUTH_PIN_LOOKUP_LIMIT`), and 3 when signed in already (`AUTH_PIN_LOOKUP_LIMIT_USER`), so it can no longer be used to find out who has an account.

## [11.10.0] - 2026-12-30

_Stable release based on [11.10.0-rc.1]._

## [11.10.0-rc.1] - 2026-12-30

### Security

- The sign-in page no longer runs code hidden in the address a visitor came from. Every application with a sign-in by Google, Facebook or Seznam should update; one with its own copy of `login.blade.php` or `components/buttons.blade.php` should take over the new way they build their links.
- Signing in returns people only to a page of the application itself, never to another site given in `prev_url` or by the page with the link.
- Email addresses and names in messages and errors such as "Invitation revoked" are shown as text, so an invitation to a crafted address can no longer run code for the manager who revokes it.

## [11.9.0] - 2026-12-29

_Stable release based on [11.9.0-rc.1]._

## [11.9.0-rc.1] - 2026-12-29

### Security

- PIN tries from IPv6 are counted by the /64 network, so changing the address within it no longer resets the limit of 5 per 10 minutes. Needs `internetguru/laravel-common` 14.16 or newer.

## [11.8.0] - 2026-12-29

_Stable release based on [11.8.0-rc.1]._

## [11.8.0-rc.1] - 2026-12-29

### Security

- A sign-in PIN is canceled after 5 wrong tries for its email address, counted across all connections, so it can no longer be guessed from many IP addresses at once.
- One email address gets at most 5 PIN emails an hour, resends included, on top of the limit per IP address.

### Changed

- Signing in with a PIN needs a cache store with atomic locks. An application with the `database` store must have the `cache_locks` table; if it is missing, create it with `php artisan make:cache-table` and migrate.

## [11.7.1] - 2026-12-29

### Security

- A sign-in with Google, Facebook or Seznam finishes only in the browser that started it, so a forged link can no longer sign a person in to, or connect them with, someone else's identity. A sign-in returning through `oauth.internetguru.io` needs its version of 2026-12-29 or newer, and the session cookie must be `SameSite=Lax`, Laravel's default.

## [11.7.0] - 2026-12-27

_Stable release based on [11.7.0-rc.1]._

## [11.7.0-rc.1] - 2026-12-27

### Changed

- The user-list now reads like the order summary: the fold's toggle (renamed "Invitations") sits directly under the heading, the fold uses tight gaps before the new-invitation form, the roles-and-permissions link and the table instead of the sections' large stacking gaps, and the table drops its card border, shadow and background to sit as plain content on the page.

## [11.6.2] - 2026-12-27

### Fixed

- The user list no longer errors under the strict translator (`11.6.1` regression). Its dropped subtitle is now passed as an empty `description` from the controller, rather than an empty `users.index.description` translation, which the translator rejects as empty.

## [11.6.1] - 2026-12-27

### Changed

- The user-list roles-and-invitations fold now reads like the order and voucher details: the invite form drops its card border, the redundant "Invitations" heading is gone, the roles & permissions link moved below the form, and the page subtitle was removed.
- Require `internetguru/laravel-common ^14.14.1`, whose base layout omits an empty subtitle.

## [11.6.0] - 2026-12-27

_Stable release based on [11.6.0-rc.1]._

## [11.6.0-rc.1] - 2026-12-27

### Changed

- Require `internetguru/laravel-common ^14.14`, for the `foldable` styles the user-list toggle needs (and the `PrivacyPolicy` the package already registers).

- The user list folds "Roles and invitations" into one collapsed toggle over the list, in place of the always-open invitations card and the inline roles reference. The toggle holds the invitation and role-request management and a link to the roles & permissions page, and opens itself when a form in it has a validation error or has just produced an invitation link. It uses laravel-common's `foldable` styles, so import `ig::common/foldable` in the application. The old `section-user-roles` class and `user-list-roles` test id are gone; an application that styled them should drop those rules.
- The roles & permissions reference moved from `/role-list` to `/roles`. The `role-list` route name is unchanged, so `route('role-list')` keeps working and now resolves to `/roles`; the old `/role-list` URL is gone.

## [11.5.0] - 2026-12-27

_Stable release based on [11.5.0-rc.1]._

## [11.5.0-rc.1] - 2026-12-27

### Added

- An account/sign-in section for laravel-common's composable privacy page: the data collected at sign-in, OAuth providers and tokens, how they are used, and per-provider deletion and revoke steps. Registered when laravel-common is present.

### Changed

- `<x-ig-user::system-notice>` always renders `<x-ig::demo-info>` above its other notices instead of only in demo mode, so the mail bar shows on localhost and whenever mail is captured. It can now appear alongside the read-only or sign-in notice rather than replacing it.

## [11.4.1] - 2026-12-23

### Security

- A manager can no longer change the role of an administrator. Before, a hand-made request could lower it, though the user detail does not offer it. Changing a role now needs `UserPolicy::crud()` on the account as well as `setRole()`, so it holds in an application with its own `setRole()` too.

## [11.4.0] - 2026-12-23

_Stable release based on [11.4.0-rc.1]._

## [11.4.0-rc.1] - 2026-12-23

### Added

- A manager invites someone to a role in the whole application, without instances: `<x-ig-user::application-members />` above the user list has the line to invite, the invitations waiting and, with `AUTH_ROLE_REQUESTS_ENABLED=true`, the requests for a role, which a user sends with `<x-ig-user::instance-request application />`. The rules are those of setting a role by hand (`UserPolicy::setRole`), and the link, limits and pruning are those of instance invitations (`ApplicationMemberships`, `AUTH_INVITATION_MAX_ROLE`). **Upgrade:** import `ig::user/instances`, which lays the card out, and `ig::user/role-list`, for the roles now shown on the same page, in `app.scss`.

### Changed

- "Users" is now "Users and roles": the invitations and requests that wait, what each role may do, closed until opened, and the list of users on a card as wide as the page, last, so it may grow. On a phone a user is a few lines instead of a table to scroll.
- The user detail is named "My account" for oneself and by the user's name for others, its cards follow each other closely, and the ways to connect are small buttons side by side, shown only for one's own account.
- `ig-common::layouts.base` no longer gets the prop `users` on the user list, which loaded every user for nothing.
- An invitation to an instance may carry `MANAGER` when `instance_invitation_max_role` allows it, never above the inviter's own role; before, it never did, whatever was set.
- The invitation link routes (`instances.invitation.show`, `instances.invitation.accept`) and the daily pruning of invitations and requests are registered without instances too; a link into an instance opens nothing while instances are off.
- **Upgrade:** the instance alias `app` is reserved for the whole application; an application declaring it in `instance_models` fails to boot.
- The view `ig-user::instances.invitation` takes `targetName` and `roleLabel`, and `ig-user::components.instance-request` takes `appName`; an application that overrides either adds them.

### Fixed

- The buttons to decline a request and to revoke an invitation tell a screen reader whose it is.

## [11.3.0] - 2026-12-21

_Stable release based on [11.3.0-rc.1]._

## [11.3.0-rc.1] - 2026-12-21

### Added

- One visitor can have 10 sign-in codes sent in an hour, whatever addresses they enter; set `AUTH_PIN_EMAIL_LIMIT` to change it or to `0` to lift it.

### Changed

- When Google's reCAPTCHA is blocked, the sign-in form says that the security check could not load instead of naming a technical field.
- The sign-in form accepts only a reCAPTCHA token fetched for it. An application overriding the form must keep the action `pin_login_form`, which `x-ig::form` sets by itself.

## [11.2.0] - 2026-12-21

_Stable release based on [11.2.0-rc.1]._

## [11.2.0-rc.1] - 2026-12-21

### Changed

- Reword the English, Czech and Danish texts for clarity and consistent terms: "Sign in" and "Sign up" instead of "Log in" and "Register", "email" instead of "e-mail" in English, and "Create an account if I don't have one" for the checkbox on the sign-in form.

### Removed

- The unused translations `user.socialite_connected` and `user.socialite_disconnected`.

## [11.1.0] - 2026-12-20

_Stable release based on [11.1.0-rc.1]._

## [11.1.0-rc.1] - 2026-12-20

### Fixed

- The README and the AI guideline reference users with `foreignUuid32For(User::class)` or `foreignUuid32()`, not `foreignIdFor()` or `foreignUlid()`.

### Changed

- Rephrase the registration checkbox on the PIN login form to "Create a new account if not exists".

## [11.0.0] - 2026-12-20

_Stable release based on [11.0.0-rc.1]._

## [11.0.0-rc.1] - 2026-12-20

### Changed

- **Breaking:** Requires laravel-common 14, and `User` is keyed by its `HasUuid32Key` trait. An application migration with `foreignIdFor(User::class)` would make a 36-character UUID column on a fresh database: change it to `foreignUuid32For(User::class)`.

## [10.8.0] - 2026-12-20

_Stable release based on [10.8.0-rc.1]._

## [10.8.0-rc.1] - 2026-12-20

### Changed

- Works with laravel-common 13.

## [10.7.0] - 2026-12-19

_Stable release based on [10.7.0-rc.1]._

## [10.7.0-rc.1] - 2026-12-19

### Changed

- The hints in the system notice read as one sentence each, with the link inside: linking an external account such as Google, installing the app, and signing in (`layouts.app-login` now takes the sign-in link as `:url`, so an application that overrides it adds the link).

## [10.6.0] - 2026-12-16

_Stable release based on [10.6.0-rc.1]._

## [10.6.0-rc.1] - 2026-12-16

### Changed

- A name, e-mail, phone or role refused on the user detail stays in its open field with the error under it, instead of a toast and a closed field.

## [10.5.1] - 2026-12-16

### Security

- Only managers and above can change an e-mail, as the user detail offers it. Before, any signed-in user could change their own with a hand-made request, without the new address being verified.

## [10.5.0] - 2026-12-14

_Stable release based on [10.5.0-rc.1]._

## [10.5.0-rc.1] - 2026-12-14

### Changed

- Allows laravel-model-browser 10.

## [10.4.0] - 2026-12-12

_Stable release based on [10.4.0-rc.1]._

## [10.4.0-rc.1] - 2026-12-12

### Changed

- The user menu, the role list and the sign-in provider icons (Google, Facebook) render with laravel-common's `x-ig::icon`, so an application no longer registers them in Font Awesome; requires laravel-common 11.3 and allows 12.

## [10.3.0] - 2026-12-12

_Stable release based on [10.3.0-rc.1]._

## [10.3.0-rc.1] - 2026-12-12

### Changed

- `SetAppLocale` extends laravel-common's new `SetAppLocale` and adds only the signed-in user's language; requires laravel-common 11.2.

### Deprecated

- `ig-user.lang_domains`; use `ig-common.lang_domains`, which reads the same `LANG_DOMAINS`.

## [10.2.1] - 2026-12-09

### Fixed

- The Sign out link in the user detail is red like Unlink, and every text link there (Edit, Unlink, Unmerge, Sign out) keeps a gap from the text before it.

## [10.2.0] - 2026-12-09

_Stable release based on [10.2.0-rc.1]._

## [10.2.0-rc.1] - 2026-12-09

### Changed

- The user detail shows the last login under the role, with a red Sign out link next to it on one's own detail instead of the Sign out button below.

## [10.1.0] - 2026-12-09

_Stable release based on [10.1.0-rc.1]._

## [10.1.0-rc.1] - 2026-12-09

### Added

- `<x-ig-user::system-notice>` takes a `sysMessageType` prop (`info` by default, or `success`, `warning`, `danger`) to show the system message as a warning or error instead of always as information.

## [10.0.3] - 2026-12-09

### Removed

- The check from 10.0.2 that skipped files such as the web app manifest when redirecting after sign-in; laravel-common 11.1.1 keeps them out of the previous page instead.

## [10.0.2] - 2026-12-09

### Fixed

- Signing in no longer lands on a file the browser fetched in the background, such as the web app manifest, instead of the page the user came from.

## [10.0.1] - 2026-12-06

### Fixed

- The package's own lock file installs laravel-common 11, so its tests and analysis run again.

## [10.0.0] - 2026-12-06

_Stable release based on [10.0.0-rc.1]._

## [10.0.0-rc.1] - 2026-12-06

### Changed

- **Breaking:** Accounts are keyed by a uuid: `users.id` becomes the 26-character value of the former `users.ulid` column, which is dropped, and every reference to a user is repointed by an irreversible migration. Everyone stays signed in: old ids are kept in `user_legacy_ids` and rewritten to the uuid in sessions and remember-me cookies on use. Pending queued jobs stop the migration, so let the queue finish first. References are found by foreign key, by name (`user_id`, `*_user_id`, `*_by`) and in polymorphic rows; `ig-user.user_references` and `ig-user.user_morphs` add any other. Back up the database and replace code treating user ids as numbers. See [User Keys](README.md#user-keys).
- **Breaking:** Requires laravel-common 11, whose `Ulid32` trait and rule are renamed to `Uuid32`.

### Fixed

- A remember-me cookie this application cannot read, or one naming a user it does not have, such as another application's on the same host, no longer shows the "signed out on this device" notice and is left alone. A deleted user's browser gets no notice either.
- The instance tables of 9.23 reference users by text in an application that already keyed users by a string, instead of failing on MySQL with an incompatible foreign key.

## [9.23.2] - 2026-12-03

### Changed

- `<x-ig-user::instance-members>` shows the member count beside its heading, e.g. "Členové (3)".

## [9.23.1] - 2026-12-02

## [9.23.0] - 2026-12-02

_Stable release based on [9.23.0-rc.1]._

## [9.23.0-rc.1] - 2026-12-02

### Added

- Per-instance roles opt-in via `AUTH_INSTANCES_ENABLED`: `HasInstanceRoles` on `User`, `HasInstanceMembers` on models in `ig-user.instance_models`, `InstanceMemberships` service, and `InstanceMemberAdded` / `InstanceMemberRemoved` events.
- Joining an instance via e-mailed one-time invitation links capped at `SUPERVISOR` by default, or via `<x-ig-user::instance-request>` join requests, rate-limited and pruned daily once settled.
- Members management via `<x-ig-user::instance-members>` at route `instances.members.index`, guarded by `UserInstancePolicy`, and self-service leave via `<x-ig-user::instance-roles>`, protecting the last manager of an instance from leaving or deleting their account.
- Dedicated instance role translations under `ig-user::user.instance-roles.*`, per-instance permissions on `/role-list`, and shared tests via `UserTests::registerInstances()`.

### Changed

- `/role-list` renders role cards in a responsive grid instead of a single narrow column.
- When instance roles are enabled, global application roles are shown only to administrators on `/role-list`, user detail, and the user menu.

## [9.22.0] - 2026-12-01

_Stable release based on [9.22.0-rc.1]._

## [9.22.0-rc.1] - 2026-12-01

### Fixed

- Signing out in a demo application ends only that browser's sign-in, because demo accounts are shared. It fires `CurrentDeviceLogout` instead of `Logout`.

## [9.21.0] - 2026-11-30

_Stable release based on [9.21.0-rc.1]._

## [9.21.0-rc.1] - 2026-11-30

### Changed

- A user's phone number is stored in E.164, accepted with or without a country code (the default region's is added, see laravel-common's `IG_PHONE_DEFAULT_REGION`), and shown on the user page as a dial link such as `+420 777 123 456`. Input that is not a phone number is refused.
- A migration converts stored phone numbers to E.164; one that cannot be read as a phone number is set to null and logged with the user id. The migration stops without a default region when a stored number lacks a country code. Requires laravel-common 10.9.
- Saving a user whose phone is not a phone number now throws `InvalidArgumentException`; validate the input with laravel-common's `Phone` rule first.

## [9.20.0] - 2026-11-26

_Stable release based on [9.20.0-rc.1]._

## [9.20.0-rc.1] - 2026-11-26

### Added

- `UserTests::register()` checks in each application that a remember-me cookie restores the signed-in user once the session has ended, and that an outdated one leaves a guest.

## [9.19.0] - 2026-11-26

_Stable release based on [9.19.0-rc.1]._

## [9.19.0-rc.1] - 2026-11-26

### Changed

- The sign-out notice ends with its sign-in link, without a period after it.

### Removed

- The `remember` and `remember_check` sanitize types; a sign-in page loaded before 9.17 and submitted after the update logs them as unmapped input.

## [9.18.0] - 2026-11-26

_Stable release based on [9.18.0-rc.1]._

## [9.18.0-rc.1] - 2026-11-26

### Changed

- The notice for an ended remembered sign-in says it was ended for security reasons.

### Removed

- The `pin_logins.remember` column, unused since 9.17.

## [9.17.0] - 2026-11-26

_Stable release based on [9.17.0-rc.1]._

## [9.17.0-rc.1] - 2026-11-26

### Added

- A browser whose remembered sign-in has ended, for example after signing out on another device, sees a warning with a link to sign in again on the first page that shows messages, as a `warning` toast of laravel-common 10.7 or later.

### Changed

- Every sign-in keeps the person signed in on the device, and each remembered return renews that for another 400 days through the `KeepRememberedSignIn` middleware, which the package appends to the `web` group. The "Stay signed in" checkbox and the `showRemember` prop of `<x-ig-user::buttons>` are gone.
- `User::sendPinLogin()` no longer takes `$remember`, so `register` and `resend` move up one place; pass them by name.
- `User::getAuthSessions()` returns the previous and back URLs only, without the remember flag.

### Removed

- The `ig-user::messages.remember_me` translation key.

### Fixed

- Deploying no longer signs out remembered people: the migration voiding remember-me cookies is removed, and cookies issued before keep working.

## [9.16.0] - 2026-11-26

_Stable release based on [9.16.0-rc.1]._

## [9.16.0-rc.1] - 2026-11-26

### Removed

- The `ig-user:migrations` publish tag: `migrate` runs the package's own migrations, and a published copy would replace the package migration of the same name. Delete any copies in `database/migrations`.

## [9.15.0] - 2026-11-26

_Stable release based on [9.15.0-rc.1]._

## [9.15.0-rc.1] - 2026-11-26

### Fixed

- The migration adding the sign-in PIN empties `token_auths` first, so it no longer fails on an application with stored sign-in tokens.

## [9.14.0] - 2026-11-26

_Stable release based on [9.14.0-rc.1]._

## [9.14.0-rc.1] - 2026-11-26

### Changed

- The add-to-homescreen guide is a dialog named by its title, closed by a visible "Zavřít" (or the browser's own "Later") and Escape, with the focus back on its trigger after; it takes the application's type, speaks Danish on Danish pages, and drops the arrow that guessed the browser's button and could point the wrong way.

### Fixed

- A remembered sign-in lasts past the session: Laravel recalls a "remember me" cookie only for a user with a password, so `User::getAuthPassword()` returns an empty string for accounts, which have none. A migration voids the cookies issued before, so a browser that kept one, such as a shared computer's, is not signed in again; current sign-ins keep their sessions. An application that overrides `getAuthPassword()` for the same reason can drop the override.

## [9.13.0] - 2026-11-23

_Stable release based on [9.13.0-rc.1]._

## [9.13.0-rc.1] - 2026-11-23

### Changed

- The login form marks the email field as invalid when the email is not registered.
- The PIN sign-in email shows only the PIN, without a link to the login page.
- Signing in with an email address that already has a valid PIN opens the verify page without a new PIN or email, and "send again" mails the same PIN, at most once a minute.

### Removed

- The `pin_login.login_page_label` translation key.

### Security

- PIN sign-in keeps the email address in the session instead of the `/pin-login/verify` URL, so it no longer lands in access logs or browser history; the verify page without it redirects to the login page.

## [9.12.0] - 2026-11-23

_Stable release based on [9.12.0-rc.1]._

## [9.12.0-rc.1] - 2026-11-23

### Changed

- `php artisan migrate` runs the package migrations on its own, so updating the package no longer needs `--tag=ig-user:migrations` published; copies an application already published still work and take precedence over the package's.
- The first three migrations skip a table or `users` columns that already exist, so an application that squashed them under other names migrates cleanly.

## [9.11.0] - 2026-11-20

_Stable release based on [9.11.0-rc.1]._

## [9.11.0-rc.1] - 2026-11-20

### Changed

- Works with laravel-common 10.

### Fixed

- `User::preferredLocale()` returns null for a user without a language instead of throwing a TypeError.

## [9.10.0] - 2026-11-14

_Stable release based on [9.10.0-rc.1]._

## [9.10.0-rc.1] - 2026-11-14

### Changed

- Roles take their label colors from the shared palette, turned by `Role::labelPaletteSeed()`, instead of a theme color by how far each role reaches.
- Failed sign-ins are logged without credentials: an OAuth account with no matching user logs only its provider and provider id, and a wrong PIN logs the account id instead of the PIN and email.
- Unexpected errors in PIN and OAuth sign-in are reported with their stack trace, and a failed OAuth callback leaves a notice in the log.

### Security

- A sign-in PIN is accepted only for the email address it was sent to.

## [9.9.0] - 2026-11-13

_Stable release based on [9.9.0-rc.1]._

## [9.9.0-rc.1] - 2026-11-13

### Changed

- Works with `internetguru/laravel-model-browser` 9, so the users list refreshes only when it changed.

## [9.8.0] - 2026-11-10

_Stable release based on [9.8.0-rc.1]._

## [9.8.0-rc.1] - 2026-11-10

### Changed

- Works with `internetguru/laravel-common` 9.

## [9.7.1] - 2026-11-07

### Security

- Livewire 4.4.8 in the lock file, against GHSA-mhf7-xp6r-6qrc.

## [9.7.0] - 2026-11-07

_Stable release based on [9.7.0-rc.1]._

## [9.7.0-rc.1] - 2026-11-07

### Added

- The user list shows each user's last login and filters by it, e.g. `logged:2026-10` or `logged:"7 days ago"..`.
- `PersonName` validation rule for a person's name, applied on the user detail form, and `User::nameFromEmail()`, which makes a readable name of an e-mail (`j.k.rowling85@x.com` gives "J. K. Rowling").

### Changed

- The user list's columns fit their content and share any spare width, and names, e-mails and last logins wrap only when space is short.

### Fixed

- Signing in with Seznam or Google without a shared name, and PIN registration, give the account a name made of the e-mail instead of a blank one, and a migration renames accounts and identities whose name is blank or has no letters or digits.

## [9.6.0] - 2026-10-30

_Stable release based on [9.6.0-rc.1]._

## [9.6.0-rc.1] - 2026-10-30

### Changed

- The user list filters name and e-mail separately (`name:`, `email:`) instead of with one `user` filter.

### Fixed

- E-mails are stored lowercase on users, identities and PIN logins, and a migration lowercases the existing ones, so signing in with Google or Seznam finds the account whatever case the provider sends.

## [9.5.0] - 2026-10-14

_Stable release based on [9.5.0-rc.1]._

## [9.5.0-rc.1] - 2026-10-14

### Changed

- The role list shows an ability a signed-out visitor has with a red minus at the first role that loses it, instead of leaving it out.

## [9.4.1] - 2026-10-08

### Fixed

- The shared tests use the lowest role of the application's own enum instead of assuming CUSTOMER, and give the users a manager views or renames that role.

## [9.4.0] - 2026-10-08

_Stable release based on [9.4.0-rc.1]._

## [9.4.0-rc.1] - 2026-10-08

### Fixed

- Signing in with a PIN logs in the application's user model, so its policies and relations work in that request.

## [9.3.0] - 2026-10-04

_Stable release based on [9.3.0-rc.1]._

## [9.3.0-rc.1] - 2026-10-04

### Added

- `UserTests::registerBrowser(demo: true)` signs in from the demo user list instead of testing the PIN form.

## [9.2.0] - 2026-10-04

_Stable release based on [9.2.0-rc.1]._

## [9.2.0-rc.1] - 2026-10-04

### Added

- `InternetGuru\LaravelUser\Testing\UserTests` adds the shared sign-in, access and user detail tests to an application's Pest suite: `register()` for HTTP tests, `registerBrowser()` for browser tests.

### Removed

- The Playwright helpers `tests/e2e/user-tests.js`; register `UserTests` instead.

## [9.1.0] - 2026-09-28

_Stable release based on [9.1.0-rc.1]._

## [9.1.0-rc.1] - 2026-09-28

### Changed

- Supports `internetguru/laravel-common` `^8`.

## [9.0.0] - 2026-09-25

_Stable release based on [9.0.0-rc.1]._

## [9.0.0-rc.1] - 2026-09-25

### Changed

- **Breaking:** Requires internetguru/laravel-model-browser 8. The user list's filter for accounts nobody signed in to is named `never-logged-in`; update links and session reads that use `never_logged_in`.

## [8.8.2] - 2026-09-23

### Fixed

- The role column in the user list is as wide as its widest label, so a label no longer spills out of it.

## [8.8.1] - 2026-09-23

### Fixed

- The test suite installs from the lock file again and expects account keys as strings.

### Changed

- CI runs only on the main branch.

## [8.8.0] - 2026-09-23

_Stable release based on [8.8.0-rc.1]._

## [8.8.0-rc.1] - 2026-09-23

### Added

- Guidelines for AI agents: `php artisan boost:update` adds how to use this package to the instructions of an application using Laravel Boost.

### Fixed

- Sending a sign-in PIN requires the reCAPTCHA token whenever reCAPTCHA is enabled, so a request leaving the field out no longer skips the check.

## [8.7.0] - 2026-09-22

_Stable release based on [8.7.0-rc.1]._

## [8.7.0-rc.1] - 2026-09-22

### Added

- System notice: `appRequired` switches the install hint to a message saying the app is mandatory.
- Danish translations of the system notice messages.

### Fixed

- The add-to-homescreen guide illustrates itself with the icon the page declares, instead of assuming `/apple-touch-icon.png`.

## [8.6.0] - 2026-09-22

_Stable release based on [8.6.0-rc.1]._

## [8.6.0-rc.1] - 2026-09-22

### Added

- Accounts carry a `ulid`, for an application that would rather address them by that than by a sequential id.

### Fixed

- Merged accounts are matched on the account key as it is written, so the grouping also holds where accounts are keyed by something other than a number.

## [8.5.0] - 2026-09-21

_Stable release based on [8.5.0-rc.1]._

## [8.5.0-rc.1] - 2026-09-21

### Changed

- The roles page leaves out what a signed-out visitor may already do, and lists each role's permissions alphabetically.
- The `AUDITOR` role is renamed to `SUPERVISOR`, with a migration moving the accounts holding it.
- The user menu opens with the account name and its role as a slim label.

## [8.4.0] - 2026-09-15

_Stable release based on [8.4.0-rc.1]._

## [8.4.0-rc.1] - 2026-09-15

### Changed

- The user list's checkbox says what ticking it does: "Include never logged-in users".

## [8.3.0] - 2026-09-14

_Stable release based on [8.3.0-rc.1]._

## [8.3.0-rc.1] - 2026-09-14

### Changed

- Roles show as labels in the user list, on a user's detail and on the roles page, each with its own icon and a colour for how far it reaches.
- Sorting and exporting the user list still use the plain role name.
- Require laravel-common 7.3 for the label.

## [8.2.2] - 2026-09-09

### Fixed

- Give the empty identity notice the same spacing as the list.

## [8.2.1] - 2026-09-09

### Fixed

- Space the identity list off the text above and the heading below.
- Require the laravel-common release that fixes the digits pipeline.

## [8.2.0] - 2026-09-09

_Stable release based on [8.2.0-rc.1]._

## [8.2.0-rc.1] - 2026-09-09

### Changed

- Name a linked identity after the part of its e-mail before the @ when the provider shares no name, so identities no longer show up as "No name". A migration fills in the identities already stored without one.

### Fixed

- Close the empty space between the list of linked identities and the buttons below it.

## [8.1.0] - 2026-09-08

_Stable release based on [8.1.0-rc.1]._

## [8.1.0-rc.1] - 2026-09-08

### Changed

- **Breaking.** The user list now hides everyone who has never signed in, whoever created their account. It used to hide only the accounts that had created themselves. `scopeFilterAutomatic` becomes `scopeLoggedIn`.
- Rename the list's checkbox to "Never-logged-in users". A filter saved from an earlier version has to be ticked again.

## [8.0.0] - 2026-09-08

_Stable release based on [8.0.0-rc.1]._

## [8.0.0-rc.1] - 2026-09-08

### Added

- Declare the field types of this package's login and profile forms, so internetguru/laravel-common can clean up what they submit. An application that has already declared a field keeps its own setting.

### Changed

- **Breaking.** Require Laravel 13, Livewire 4, internetguru/laravel-common 7 and internetguru/laravel-model-browser 7. Support for Laravel 9 through 12, Livewire 3 and earlier releases of both packages is dropped.

## [7.14.0] - 2026-09-07

_Stable release based on [7.14.0-rc.1]._

## [7.14.0-rc.1] - 2026-09-07

## [7.13.3] - 2026-09-07

### Fixed

- Fix user roles page description translation.

## [7.13.2] - 2026-09-03

### Fixed

- Fix tests.

## [7.13.1] - 2026-09-03

### Fixed

- Fix Seznam icon on login page.

## [7.13.0] - 2026-09-02

_Stable release based on [7.13.0-rc.1]._

## [7.13.0-rc.1] - 2026-09-02

### Changed

- User list: the separate name and e-mail filters are merged into a single `user` filter matching either column (requires laravel-model-browser ^6.2).

## [7.12.0] - 2026-09-01

_Stable release based on [7.12.0-rc.1]._

## [7.12.0-rc.1] - 2026-09-01

### Added

- Roles and permissions page at `/role-list`, derived from the policies themselves: every
  ability is invoked once per role and the results are reduced to what each role gains or loses
  compared to the role below it. Applications name the abilities with `role-list` translation
  lines and teach `PolicyArgumentResolver` about their own models.
- `viewRoleList` user policy ability, open to every signed-in account by default.

## [7.11.2] - 2026-08-31

### Fixed

- Grey out added accounts instead of dropping them from the list.

## [7.11.1] - 2026-08-31

### Fixed

- List a short set of merge candidates without a search box.

## [7.11.0] - 2026-08-31

_Stable release based on [7.11.0-rc.1]._

## [7.11.0-rc.1] - 2026-08-31

### Added

- List of accounts to merge with, each row carrying an add button and an added account keeping
  its greyed out row. Up to ten candidates are listed straight away; a longer list is searched
  by typing, matching name and e-mail without diacritics, and a query matching more than ten
  accounts asks for a narrower one.
- Bounded merge candidate list: embedded in the page up to `AUTH_MERGE_INLINE_LIMIT`, searched
  over the new `users.merge-candidates` endpoint above it.
- Seznam.cz brand mark via the new `provider-icon` component, which falls back to
  `services.<provider>.icon`.
- Description of what connecting an identity gives the user.

### Changed

- Reword the merged accounts description and both empty states on the user detail.
- `mergeCandidateOptions()` takes a search string and a row limit, and returns the name and the
  e-mail as separate keys instead of one `name (email)` label.
- Update the Facebook brand colour to its current blue (`#1877F2`).

## [7.10.1] - 2026-08-31

### Changed

- Update composer packages and add support for laravel-common v6.

## [7.10.0] - 2026-08-27

_Stable release based on [7.10.0-rc.1]._

## [7.10.0-rc.1] - 2026-08-27

### Added

- Configurable minimum role for the system notice install hint via `AUTH_SYSTEM_NOTICE_ROLE`
  (`ig-user.system_notice_role`), defaults to `operator`.

## [7.9.0] - 2026-08-27

_Stable release based on [7.9.0-rc.1]._

## [7.9.0-rc.1] - 2026-08-27

### Changed

- Disable account merging by default, enable it with `AUTH_MERGE_ENABLED=true`.
- Create the user account only after the registration is finished, i.e. once the PIN
  confirms the email address (OAuth already registered after the provider callback).
  Pending registrations live in `pin_logins` with a `null` `user_id` and a new `email` column.

## [7.8.0] - 2026-08-27

_Stable release based on [7.8.0-rc.1]._

## [7.8.0-rc.1] - 2026-08-27

## [7.7.3] - 2026-08-23

### Changed

- Update laravel-model-browser to v6.

## [7.7.2] - 2026-08-18

### Fixed

- Fix merge user view styles.

## [7.7.1] - 2026-08-18

### Fixed

- Socialite register logs the user in when the identity or its e-mail is already registered.

## [7.7.0] - 2026-08-18

_Stable release based on [7.7.0-rc.1]._

## [7.7.0-rc.1] - 2026-08-18

### Added

- Merge user accounts: several accounts belonging to the same person form a group, and
  consumers scope owned rows to the whole group via `$user->mergedIds()`. Managers administer
  the group from the user detail page. Requires the new `user_merges` migration.

## [7.6.0] - 2026-08-17

_Stable release based on [7.6.0-rc.1]._

## [7.6.0-rc.1] - 2026-08-17

### Added

- Add to home screen guide behind the `use-app` system notice, opt-in via `ig::user-js`.

## [7.5.2] - 2026-08-06

### Fixed

- Fix standalone and login system-notice messages.

## [7.5.1] - 2026-08-06

### Fixed

- Fix system-notice translations.

## [7.5.0] - 2026-08-06

_Stable release based on [7.5.0-rc.1]._

## [7.5.0-rc.1] - 2026-08-06

### Added

- Add system-notice blade component.

## [7.4.0] - 2026-07-22

_Stable release based on [7.4.0-rc.1]._

## [7.4.0-rc.1] - 2026-07-22

### Added

- Add `AUTH_LOGIN_ENABLED`, default `true`; set it to `false` to disable login — `/login`, `/register`, `/pin-login`, the PIN endpoints and socialite login/register return 404, and the user menu hides its login link. Logout, user routes and socialite connect/disconnect stay available.

## [7.3.2] - 2026-07-20

### Fixed

- Fix redirecting to the intended url.

## [7.3.1] - 2026-07-08

### Fixed

- Fix user-menu button.

## [7.3.0] - 2026-07-07

_Stable release based on [7.3.0-rc.1]._

## [7.3.0-rc.1] - 2026-07-07

### Added

- Show a "No linked identities yet." placeholder under Identities on the user details page when the user has no linked identities.

### Changed

- Move "Log out" from the user menu to the user details page; "User details" is now the last item in the user menu.
- Rename English action labels to "Sign in" / "Sign up" / "Sign out" / "Signed in as :name."; page/route names keep the "login" wording.

## [7.2.1] - 2026-07-02

### Changed

- Always remember demo login.

## [7.2.0] - 2026-06-15

_Stable release based on [7.2.0-rc.1]._

## [7.2.0-rc.1] - 2026-06-15

### Changed

- Auto-submit the PIN verification form once the last digit is entered; the submit button remains for special cases.

## [7.1.0] - 2026-06-15

_Stable release based on [7.1.0-rc.1]._

## [7.1.0-rc.1] - 2026-06-15

### Changed

- Check and disable "register checkbox" when manager does not exists.

## [7.0.2] - 2026-06-11

### Fixed

- Fix composer.lock mistmatch requirement.

## [7.0.1] - 2026-06-03

### Fixed

- Fix composer model-browser version.

## [7.0.0] - 2026-06-03

_Stable release based on [7.0.0-rc.1]._

## [7.0.0-rc.1] - 2026-06-03

### Changed

- Use laravel-model-browser v5.

### Fixed

- Self-close the `<livewire:table-model-browser />` tag on the users page.

## [6.7.2] - 2026-06-02

### Fixed

- Add support for livewire 4 and laravel 12 and 13.

## [6.7.1] - 2026-06-01

### Fixed

- Fix intended url redirect after login.

## [6.7.0] - 2026-05-27

_Stable release based on [6.7.0-rc.1]._

## [6.7.0-rc.1] - 2026-05-27

- Sort the demo users from manager to the operator.

## [6.6.3] - 2026-04-11

### Fixed

- Update translations.

## [6.6.2] - 2026-04-10

### Fixed

- Update login messages translations.

## [6.6.1] - 2026-04-10

### Fixed

- Align user edit history and show it only for managers+.

## [6.6.0] - 2026-04-07

_Stable release based on [6.6.0-rc.1]._

## [6.6.0-rc.1] - 2026-04-07

### Added

- Add dynamic `is{Role}()` and `is{Role}Plus()` methods on User model.


## [6.5.0] - 2026-04-04

_Stable release based on [6.5.0-rc.1]._

## [6.5.0-rc.1] - 2026-04-04

### Added

- Add complex e2e tests for normal and demo login, registration, and PIN login flows.

## [6.4.7] - 2026-04-01

### Fixed

- Fix changelog.

## [6.4.6] - 2026-04-01

### Changed

- Update persistent login checkbox label.

## [6.4.5] - 2026-03-28

### Fixed

- Fix automatic lang detection.

## [6.4.4] - 2026-03-28

### Fixed

- Fix switching between lang domains.

## [6.4.3] - 2026-03-28

### Fixed

- Fix switching between lang domains.

## [6.4.2] - 2026-03-28

### Fixed

- Fix tests.

## [6.4.1] - 2026-03-28

### Fixed

- Add lang-domains into config from laravel-common.

## [6.4.0] - 2026-03-28

_Stable release based on [6.4.0-rc.1]._

## [6.4.0-rc.1] - 2026-03-28

### Added

- Support lang domains.

## [6.3.0] - 2026-03-22

_Stable release based on [6.3.0-rc.1]._

## [6.3.0-rc.1] - 2026-03-22

### Added

- Implement association history.

## [6.2.6] - 2026-03-22

### Fixed

- Do not shrink pin-login back link.

## [6.2.5] - 2026-03-15

### Fixed

- Log invalid pin login attempt.

## [6.2.4] - 2026-03-15

### Fixed

- Fix success login message and redirect.

## [6.2.3] - 2026-03-15

### Fixed

- Fix registering new user create random phone number.

## [6.2.2] - 2026-03-15

### Fixed

- Fix success login redirect.

## [6.2.1] - 2026-03-15

### Fixed

- Fix translations ~ restore and update.
- Clean-up token auth files.

## [6.2.0] - 2026-03-14

_Stable release based on [6.2.0-rc.1]._

## [6.2.0-rc.1] - 2026-03-14

### Added

- Add unified login/register page combining socialite, PIN login, and registration into a single view.
- Add "Remember me" checkbox on login page, persisted through PIN login flow.
- Add "Create a new account if not found" checkbox for inline registration via PIN login.
- Add `remember` and `register` columns to `pin_logins` table.
- Add feature tests for PIN login controller.

### Changed

- Redirect `/register` and `/pin-login` routes to unified `/login` page.
- Remove separate register, register-email, and pin-login views and controllers.
- Remove `/send/{user}` PIN login route in favor of form-based sending only.

### Fixed

- Avoid redirecting to login-related URLs after authentication to prevent losing flash data.
- Add default value to `token` column in migration rollback.

## [6.1.4] - 2026-03-12

### Changed

- Update translations.

## [6.1.3] - 2026-03-11

### Fixed

- Fix pin page verify styles.

## [6.1.2] - 2026-03-11

### Changed

- Reduce PIN lifetime from 1 hour to 10 minutes.
- Reduce PIN resend throttle from 5 minutes to 1 minute.
- Rename `token_auths` database table to `pin_logins`.
- Redirect to PIN verify page after sending PIN email.
- Simplify PIN email: remove button, show PIN and login link as plain text.
- Show generic "Invalid code" message for all PIN errors (expired, invalid, not found).
- Remove reference number from PIN login emails (subject and footer).
- Stay on PIN verify page when PIN is invalid or expired.
- Add "Resend code" button on PIN verify page, reusing existing send form endpoint.
- Pass user email as URL query parameter throughout PIN login flow.

### Fixed

- New feature 'hotfix-petrzpav'.

## [6.1.1] - 2026-03-08

### Fixed

- Fix pin login.

## [6.1.0] - 2026-03-08

_Stable release based on [6.1.0-rc.1]._

## [6.1.0-rc.1] - 2026-03-08

## [6.1.0] - 2026-03-08

### Added

- Add PIN login replacing token auth (6-digit PIN with IG- prefix).
- Add PIN input component with Alpine.js (paste, backspace, arrow key support).
- Add PIN verification page with autofocus.
- Add throttle middleware on PIN verify route (3 attempts per hour).
- Move user navigation translations from laravel-common to laravel-user.

### Changed

- Rename all token-auth routes, views, controllers, and translations to pin-login.
- Set PIN expiry to 2 days.

### Removed

- Remove token-based authentication (URL callback with signed token).

## [6.0.1] - 2026-03-04

### Changed

- Treat invalid provider / action as 404 instead of logging error.

## [6.0.0] - 2026-02-25

_Stable release based on [6.0.0-rc.1]._

## [6.0.0-rc.1] - 2026-02-25

### Changed

- Update laravel common to v5 and laravel model browser to v4.

## [5.3.1] - 2026-02-25

### Fixed

- Fix readme.

## [5.3.0] - 2026-02-18

_Stable release based on [5.3.0-rc.1]._

## [5.3.0-rc.1] - 2026-02-18

### Added

- Add migration for created_by (auto-set to auth user id) and logged_at.
- Save logged_at on every successful login via authenticated method.
- Add scopeFilterAutomatic to hide unused automatic accounts in summary.
- Allow registration to reuse automatic accounts.
- Skip automatic users in getDemoUsers method.

## [5.2.1] - 2026-02-15

### Fixed

- Review inputs autocomplete attributes.

## [5.2.0] - 2026-02-14

_Stable release based on [5.2.0-rc.1]._

## [5.2.0-rc.1] - 2026-02-14

### Added

- Add optional phone number to user settings.

## [5.1.2] - 2026-02-07

### Changed

- Auto-apply laravel-model-browser filters.

## [5.1.1] - 2026-02-07

### Fixed

- Use whereLikeUnaccented in summary query.

## [5.1.0] - 2026-02-04

_Stable release based on [5.1.0-rc.1]._

## [5.1.0-rc.1] - 2026-02-04

# Added

- Add user preferences table with simple set and get methods.

## [5.0.0] - 2026-02-04

_Stable release based on [5.0.0-rc.1]._

## [5.0.0-rc.1] - 2026-02-04

- Use laravel-model-browser v3 for user list and filters.

## [4.2.11] - 2026-01-31

### Fixed

- Show email in identity not found message.

## [4.2.10] - 2026-01-25

### Fixed

- Fix pushing workflow badges.

## [4.2.9] - 2026-01-25

### Fixed

- Fix github worflow is sometimes canceled.

## [4.2.8] - 2026-01-25

### Fixed

- Fix workflow concurrency between repos.

## [4.2.7] - 2026-01-25

### Fixed

- Fix github workflow concurrency.

## [4.2.6] - 2026-01-25

### Changed

- Update license to CC BY-NC-SA 4.0.

## [4.2.5] - 2026-01-18

### Fixed

- Update IG user seeder emails to @internetguru.io.

## [4.2.4] - 2026-01-05

### Fixed

- Fix getByEmail is optional.

## [4.2.3] - 2026-01-05

### Fixed

- Fix use detail visual and socialite connect email.

## [4.2.2] - 2026-01-05

### Changed

- Swap user detail socialite name and email.

## [4.2.1] - 2026-01-05

### Fixed

- Make socialite email optional instead of removing it completely.

## [4.2.0] - 2026-01-05

_Stable release based on [4.2.0-rc.1]._

## [4.2.0-rc.1] - 2026-01-05

### Changed

- Restrict Socialite email usage to register/connect actions and ensure it fails gracefully if the email is absent.

## [4.1.8] - 2026-01-04

### Fixed

- Update the log level for failed logins to info instead of warning.

## [4.1.7] - 2025-12-21

### Fixed

- Fix test import for recaptcha, fix local tests php version.

## [4.1.6] - 2025-12-21

### Fixed

- Fix composer dependencies.

## [4.1.5] - 2025-12-16

### Fixed

- Fix registration email language.

## [4.1.4] - 2025-12-15

### Added

- Add autocomplete to inputs.

## [4.1.3] - 2025-12-11

### Added

- Add User::publicRolesArray function.

## [4.1.2] - 2025-12-04

### Fixed

- Use providers dynamically using providers() function.

## [4.1.1] - 2025-12-04

### Fixed

- Adjust user list column widths.

## [4.1.0] - 2025-12-04

_Stable release based on [4.1.0-rc.1]._

## [4.1.0-rc.1] - 2025-12-04

### Changed

- Only admin can see other admins in user list.

## [4.0.0] - 2025-12-02

_Stable release based on [4.0.0-rc.1]._

## [4.0.0-rc.1] - 2025-12-02

### Changed

- Use laravel-common v4 recaptcha.
- Update PHP requirement to ^8.4.

## [3.0.0] - 2025-11-14

_Stable release based on [3.0.0-rc.1]._

## [3.0.0-rc.1] - 2025-11-14

### Changed

- Use laravel-common v3 notifications.

## [2.9.6] - 2025-11-11

### Fixed

- Fix tests.

## [2.9.5] - 2025-11-11

### Fixed

- Fallback socialite user missing name to No name.

## [2.9.4] - 2025-11-11

### Fixed

- Redistribute user columns widths.

## [2.9.3] - 2025-11-06

### Fixed

- Fix missing To name when sending User notification.

## [2.9.2] - 2025-11-05

### Fixed

- Add missing WithSocialite trait.

## [2.9.1] - 2025-11-05

### Fixed

- Fix user seeder use.

## [2.9.0] - 2025-11-05

_Stable release based on [2.9.0-rc.1]._

## [2.9.0-rc.1] - 2025-11-05

### Added

- Add IgUserSeeder.

## [2.8.1] - 2025-10-19

### Fixed

- Fix success login redirect message lang.

## [2.8.0] - 2025-10-09

_Stable release based on [2.8.0-rc.1]._

## [2.8.0-rc.1] - 2025-10-09

### Changed

- Separate login and demo-login views and add demo-login title and description translations.

## [2.7.0] - 2025-10-02

_Stable release based on [2.7.0-rc.1]._

## [2.7.0-rc.1] - 2025-10-02

### Changed

- Login and logout preserving current language.

## [2.6.0] - 2025-10-01

_Stable release based on [2.6.0-rc.1]._

## [2.6.0-rc.1] - 2025-10-01

### Added

- Check `session.expire_on_close` and `session.lifetime` in `LaravelUserServiceProvider`.

## [2.5.10] - 2025-10-01

### Changed

- Update error message.

## [2.5.9] - 2025-09-24

### Added

- Add title to user menu icon.

## [2.5.8] - 2025-09-22

### Fixed

- Fix demo login.

## [2.5.7] - 2025-09-22

### Fixed

- Fix return void.

## [2.5.6] - 2025-09-22

### Fixed

- Fix login redirect in demo.

## [2.5.5] - 2025-09-19

### Fixed

- Fix plain text email newlines

## [2.5.4] - 2025-09-19

### Fixed

- Fix plan text email crlf

## [2.5.3] - 2025-09-19

### Added

- Add signature to emails

## [2.5.2] - 2025-09-19

### Fixed

- Fix email blades

## [2.5.1] - 2025-09-19

### Changed

- Simplify an error message

## [2.5.0] - 2025-09-18

_Stable release based on [2.5.0-rc.1]._

## [2.5.0-rc.1] - 2025-09-18

## [2.4.5] - 2025-09-08

### Fixed

- Fix user summary heading.

## [2.4.4] - 2025-09-04

### Fixed

- Make demo login use user success login redirect.

## [2.4.3] - 2025-09-03

### Fixed

- Fix calling providers().

## [2.4.2] - 2025-09-03

### Fixed

- Fix provider buttons.

## [2.4.1] - 2025-09-03

### Fixed

- Fix getting Provider.

## [2.4.0] - 2025-09-03

_Stable release based on [2.4.0-rc.1]._

## [2.4.0-rc.1] - 2025-09-03

### Changed

- Make Provider enum customizable.

## [2.3.4] - 2025-09-02

### Fixed

- Update one time login success message.

## [2.3.3] - 2025-09-02

### Fixed

- Change "Registration successful" to "Registered as :name".

## [2.3.2] - 2025-09-02

### Fixed

- Fix login and connect to first check connected user fallback to email user.

## [2.3.1] - 2025-09-02

### Fixed

- Add missing InteractWithQueue and SerializesModels to TokenAuthNotification.

## [2.3.0] - 2025-08-25

_Stable release based on [2.3.0-rc.1]._

## [2.3.0-rc.1] - 2025-08-25

### Added

- Add danish translation.

## [2.2.5] - 2025-08-18

### Fixed

- Fix login and connect.

## [2.2.4] - 2025-08-18

### Fixed

- Fix socialite login and connect.

## [2.2.3] - 2025-08-17

### Fixed

- Do not show error when already connected on login.

## [2.2.2] - 2025-08-17

### Changed

- Show success login message in login and connect instead of connected message.

## [2.2.1] - 2025-08-17

### Fixed

- Return to prev url instead of back after login and connect.

## [2.2.0] - 2025-08-17

_Stable release based on [2.2.0-rc.1]._

## [2.2.0-rc.1] - 2025-08-17

### Changed

- Change socialite `login` to `loginAndConnect`.

## [2.1.1] - 2025-07-29

### Fixed

- Fix success login redir types.

## [2.1.0] - 2025-07-29

_Stable release based on [2.1.0-rc.1]._

## [2.1.0-rc.1] - 2025-07-29

### Changed

- Separate `successLoginRedirect` to be customizable in `User` model.

## [2.0.6] - 2025-07-24

### Fixed

- Fix one time login return back with input.

## [2.0.5] - 2025-06-26

### Fixed

- Revert last hotfix.

## [2.0.4] - 2025-06-26

### Fixed

- Do not save lang if system is readonly.

## [2.0.3] - 2025-05-28

### Fixed

- Fix missing email footer.

## [2.0.2] - 2025-05-20

### Fixed

- Fix one time login email subject.

## [2.0.1] - 2025-05-15

### Fixed

- Fix laravel common requirement version to ^2

## [2.0.0] - 2025-05-15

_Stable release based on [2.0.0-rc.1]._

## [2.0.0-rc.1] - 2025-05-15

### Changed

- Update `laravel-common` version to `^2`.
- Use `IgMailMessage` in notifications.

## [1.0.0] - 2025-05-09

_Stable release based on [1.0.0-rc.1]._

## [1.0.0-rc.1] - 2025-05-09

### Added

- Use `internetguru/laravel-common` recaptcha.

### Changed

- Change `laravel-common` version to `^1`.
- Change `laravel-model-browser` version to `^1`.

## [0.16.1] - 2025-05-08

### Fixed

- Fix Provider check services config.

## [0.16.0] - 2025-05-08

_Stable release based on [0.16.0-rc.1]._

## [0.16.0-rc.1] - 2025-05-08

## Added

- Allow disabling a provider in the configuration by setting `enabled` to `false`.

## [0.15.1] - 2025-04-25

### Fixed

- Change laravel-common and laravel-model-browser version to `^0`.

## [0.15.0] - 2025-04-17

_Stable release based on [0.15.0-rc.1]._

## [0.15.0-rc.1] - 2025-04-17

### Changed

- Update laravel-common version to `^0.13`.

## [0.14.1] - 2025-04-16

### Fixed

- Fix model browser version to `^0.12`.

## [0.14.0] - 2025-04-16

_Stable release based on [0.14.0-rc.1]._

## [0.14.0-rc.1] - 2025-04-16

### Changed

- Update laravel-common version to `^0.12`.
- Update laravel-model-browser version to `^0.10`.


## [0.13.0] - 2025-04-16

_Stable release based on [0.13.0-rc.1]._

## [0.13.0-rc.1] - 2025-04-16

### Changed

- Update laravel-common version to `^0.11`.
- Update laravel-model-browser version to `^0.9`.

## [0.12.3] - 2025-04-15

### Fixed

- Disable editable on login forms.

## [0.12.2] - 2025-04-11

### Fixed

- Update laravel-common version to `^0.10`.

## [0.12.1] - 2025-04-09

### Fixed

- Update laravel-common version to `^0.9`.

## [0.12.0] - 2025-04-09

_Stable release based on [0.12.0-rc.1]._

## [0.12.0-rc.1] - 2025-04-09

### Added

- Configure user list column widths.

### Changed

- Update laravel-model-browser to `^0.8`.

## [0.11.0] - 2025-04-07

_Stable release based on [0.11.0-rc.1]._

## [0.11.0-rc.1] - 2025-04-07

### Changed

- Update laravel-common to `^0.8`.

## [0.10.6] - 2025-04-07

### Fixed

- Fix routes are not in web middleware group.

## [0.10.5] - 2025-04-03

### Fixed

- Fix redirect to previous page after login.

## [0.10.4] - 2025-04-01

### Fixed

- Update laravel-common to `^0.7`.

## [0.10.3] - 2025-03-24

### Fixed

- Fix getting role in registerUser method.

## [0.10.2] - 2025-03-14

### Fixed

- Adjust connect identity header styles.

## [0.10.1] - 2025-03-14

### Fixed

- Do not format user emails.

## [0.10.0] - 2025-03-14

_Stable release based on [0.10.0-rc.1]._

## [0.10.0-rc.1] - 2025-03-14

### Changed

- Use laravel-common base view instead of own.

## [0.9.1] - 2025-03-13

### Fixed

- Fix missed debug.

## [0.9.0] - 2025-03-13

_Stable release based on [0.9.0-rc.1]._

## [0.9.0-rc.1] - 2025-03-13

### Changed

- Use email templates from `laravel-common`.

## [0.8.0] - 2025-03-13

_Stable release based on [0.8.0-rc.1]._

## [0.8.0-rc.1] - 2025-03-13

### Added

- Add `editable-skip` class to user detail forms.
- Show provider name next to user name in user detail.

### Changed

- Update translations.

### Fixed

- Fix missing registratioín success message.

### Removed

- Remove `primary` after user name in user detail.

## [0.7.0] - 2025-03-04

_Stable release based on [0.7.0-rc.1]._

## [0.7.0-rc.1] - 2025-03-04

### Added

- Add custom unique email validation message.
- Add custom user auth error.

### Changed

- Update translations.
- Do not show user role next to user name in user dropdown menu.
- Make user dropdown menu wider with max width.

## [0.6.0] - 2025-03-04

_Stable release based on [0.6.0-rc.1]._

## [0.6.0-rc.1] - 2025-03-04

### Changed

- Update laravel-model-browser version to `0.6`.

## [0.5.0] - 2025-02-27

_Stable release based on [0.5.0-rc.1]._

## [0.5.0-rc.1] - 2025-02-27

### Changed

- Update laravel-model-browser version to `0.5`.

## [0.4.5] - 2025-02-27

### Fixed

- Fix user detail translation.

## [0.4.4] - 2025-02-27

### Fixed

- Update user detail edit translations.

## [0.4.3] - 2025-02-26

### Fixed

- Fix saving user role validation.

## [0.4.2] - 2025-02-26

### Fixed

- Fix user role select translations.

## [0.4.1] - 2025-02-26

### Fixed

- Fix role select to be dynamic.

## [0.4.1] - 2025-02-26

## [0.4.0] - 2025-02-24

_Stable release based on [0.4.0-rc.1]._

## [0.4.0-rc.1] - 2025-02-24

### Changed

- Update laravel-model-browser version to `0.4`.

## [0.3.0] - 2025-02-23

_Stable release based on [0.3.0-rc.1]._

## [0.3.0-rc.1] - 2025-02-23

### Changed

- Update laravel-model-browser version to `0.3`.

## [0.2.5] - 2025-02-19

### Fixed

- Fix default user list sort.

## [0.2.4] - 2025-02-19

### Fixed

- Add missing user filter.

## [0.2.3] - 2025-02-19

### Fixed

- Fix default role translations.

## [0.2.2] - 2025-02-19

### Fixed

- Fix ig require versions.

## [0.2.1] - 2025-02-19

### Fixed

- Add minimum stability dev.

## [0.2.0] - 2025-02-19

_Stable release based on [0.2.0-rc.1]._

## [0.2.0-rc.1] - 2025-02-19

## [0.1.2] - 2024-11-07

### Fixed

- Rename laravel-auth to laravel-user.

## [0.1.1] - 2024-11-06

### Fixed

- Update composer.

## [0.1.0] - 2024-10-07

_Stable release based on [0.1.0-rc.1]._

## [0.1.0-rc.1] - 2024-10-07

## [0.0.0] - 2024-10-07

### Added

- New changelog file.

[Unreleased]: https://github.com/internetguru/laravel-user/compare/staging...dev
[12.6.0]: https://github.com/internetguru/laravel-user/compare/v12.5.0...v12.6.0
[12.6.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v12.5.0...staging
[12.5.0]: https://github.com/internetguru/laravel-user/compare/v12.4.0...v12.5.0
[12.5.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v12.4.0...staging
[12.4.0]: https://github.com/internetguru/laravel-user/compare/v12.3.0...v12.4.0
[12.4.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v12.3.0...staging
[12.3.0]: https://github.com/internetguru/laravel-user/compare/v12.2.0...v12.3.0
[12.3.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v12.2.0...staging
[12.2.0]: https://github.com/internetguru/laravel-user/compare/v12.1.0...v12.2.0
[12.2.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v12.1.0...staging
[12.1.0]: https://github.com/internetguru/laravel-user/compare/v12.0.1...v12.1.0
[12.1.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v12.0.1...staging
[12.0.1]: https://github.com/internetguru/laravel-user/compare/v12.0.0...v12.0.1
[12.0.0]: https://github.com/internetguru/laravel-user/compare/v11.12.0...v12.0.0
[12.0.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.12.0...staging
[11.12.0]: https://github.com/internetguru/laravel-user/compare/v11.11.1...v11.12.0
[11.12.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.11.1...staging
[11.11.1]: https://github.com/internetguru/laravel-user/compare/v11.11.0...v11.11.1
[11.11.0]: https://github.com/internetguru/laravel-user/compare/v11.10.0...v11.11.0
[11.11.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v11.10.0
[11.10.0]: https://github.com/internetguru/laravel-user/compare/v11.9.0...v11.10.0
[11.10.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v11.9.0
[11.9.0]: https://github.com/internetguru/laravel-user/compare/v11.8.0...v11.9.0
[11.9.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.8.0...staging
[11.8.0]: https://github.com/internetguru/laravel-user/compare/v11.7.1...v11.8.0
[11.8.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.7.1...staging
[11.7.1]: https://github.com/internetguru/laravel-user/compare/v11.7.0...v11.7.1
[11.7.0]: https://github.com/internetguru/laravel-user/compare/v11.6.2...v11.7.0
[11.7.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.6.2...staging
[11.6.2]: https://github.com/internetguru/laravel-user/compare/v11.6.1...v11.6.2
[11.6.1]: https://github.com/internetguru/laravel-user/compare/v11.6.0...v11.6.1
[11.6.0]: https://github.com/internetguru/laravel-user/compare/v11.5.0...v11.6.0
[11.6.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.5.0...staging
[11.5.0]: https://github.com/internetguru/laravel-user/compare/v11.4.1...v11.5.0
[11.5.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.4.1...staging
[11.4.1]: https://github.com/internetguru/laravel-user/compare/v11.4.0...v11.4.1
[11.4.0]: https://github.com/internetguru/laravel-user/compare/v11.3.0...v11.4.0
[11.4.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v11.3.0
[11.3.0]: https://github.com/internetguru/laravel-user/compare/v11.2.0...v11.3.0
[11.3.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.2.0...staging
[11.2.0]: https://github.com/internetguru/laravel-user/compare/v11.1.0...v11.2.0
[11.2.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.1.0...staging
[11.1.0]: https://github.com/internetguru/laravel-user/compare/v11.0.0...v11.1.0
[11.1.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v11.0.0...staging
[11.0.0]: https://github.com/internetguru/laravel-user/compare/v10.8.0...v11.0.0
[11.0.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v10.8.0...staging
[10.8.0]: https://github.com/internetguru/laravel-user/compare/v10.7.0...v10.8.0
[10.8.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v10.7.0...staging
[10.7.0]: https://github.com/internetguru/laravel-user/compare/v10.6.0...v10.7.0
[10.7.0-rc.1]: https://github.com/internetguru/laravel-user/compare/v10.6.0...staging
[10.6.0]: https://github.com/internetguru/laravel-user/compare/v10.5.1...v10.6.0
[10.6.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v10.5.1
[10.5.1]: https://github.com/internetguru/laravel-user/compare/v10.5.0...v10.5.1
[10.5.0]: https://github.com/internetguru/laravel-user/compare/v10.4.0...v10.5.0
[10.5.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v10.4.0
[10.4.0]: https://github.com/internetguru/laravel-user/compare/v10.3.0...v10.4.0
[10.4.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v10.3.0
[10.3.0]: https://github.com/internetguru/laravel-user/compare/v10.2.1...v10.3.0
[10.3.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v10.2.1
[10.2.1]: https://github.com/internetguru/laravel-user/compare/v10.2.0...v10.2.1
[10.2.0]: https://github.com/internetguru/laravel-user/compare/v10.1.0...v10.2.0
[10.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v10.1.0
[10.1.0]: https://github.com/internetguru/laravel-user/compare/v10.0.3...v10.1.0
[10.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v10.0.3
[10.0.3]: https://github.com/internetguru/laravel-user/compare/v10.0.2...v10.0.3
[10.0.2]: https://github.com/internetguru/laravel-user/compare/v10.0.1...v10.0.2
[10.0.1]: https://github.com/internetguru/laravel-user/compare/v10.0.0...v10.0.1
[10.0.0]: https://github.com/internetguru/laravel-user/compare/v9.23.2...v10.0.0
[10.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.23.2
[9.23.2]: https://github.com/internetguru/laravel-user/compare/v9.23.1...v9.23.2
[9.23.1]: https://github.com/internetguru/laravel-user/compare/v9.23.0...v9.23.1
[9.23.0]: https://github.com/internetguru/laravel-user/compare/v9.22.0...v9.23.0
[9.23.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.22.0
[9.22.0]: https://github.com/internetguru/laravel-user/compare/v9.21.0...v9.22.0
[9.22.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.21.0
[9.21.0]: https://github.com/internetguru/laravel-user/compare/v9.20.0...v9.21.0
[9.21.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.20.0
[9.20.0]: https://github.com/internetguru/laravel-user/compare/v9.19.0...v9.20.0
[9.20.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.19.0
[9.19.0]: https://github.com/internetguru/laravel-user/compare/v9.18.0...v9.19.0
[9.19.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.18.0
[9.18.0]: https://github.com/internetguru/laravel-user/compare/v9.17.0...v9.18.0
[9.18.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.17.0
[9.17.0]: https://github.com/internetguru/laravel-user/compare/v9.16.0...v9.17.0
[9.17.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.16.0
[9.16.0]: https://github.com/internetguru/laravel-user/compare/v9.15.0...v9.16.0
[9.16.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.15.0
[9.15.0]: https://github.com/internetguru/laravel-user/compare/v9.14.0...v9.15.0
[9.15.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.14.0
[9.14.0]: https://github.com/internetguru/laravel-user/compare/v9.13.0...v9.14.0
[9.14.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.13.0
[9.13.0]: https://github.com/internetguru/laravel-user/compare/v9.12.0...v9.13.0
[9.13.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.12.0
[9.12.0]: https://github.com/internetguru/laravel-user/compare/v9.11.0...v9.12.0
[9.12.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.11.0
[9.11.0]: https://github.com/internetguru/laravel-user/compare/v9.10.0...v9.11.0
[9.11.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.10.0
[9.10.0]: https://github.com/internetguru/laravel-user/compare/v9.9.0...v9.10.0
[9.10.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.9.0
[9.9.0]: https://github.com/internetguru/laravel-user/compare/v9.8.0...v9.9.0
[9.9.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.8.0
[9.8.0]: https://github.com/internetguru/laravel-user/compare/v9.7.1...v9.8.0
[9.8.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.7.1
[9.7.1]: https://github.com/internetguru/laravel-user/compare/v9.7.0...v9.7.1
[9.7.0]: https://github.com/internetguru/laravel-user/compare/v9.6.0...v9.7.0
[9.7.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.6.0
[9.6.0]: https://github.com/internetguru/laravel-user/compare/v9.5.0...v9.6.0
[9.6.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.5.0
[9.5.0]: https://github.com/internetguru/laravel-user/compare/v9.4.1...v9.5.0
[9.5.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.4.1
[9.4.1]: https://github.com/internetguru/laravel-user/compare/v9.4.0...v9.4.1
[9.4.0]: https://github.com/internetguru/laravel-user/compare/v9.3.0...v9.4.0
[9.4.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.3.0
[9.3.0]: https://https://github.com/internetguru/laravel-user/compare/v9.2.0...v9.3.0
[9.3.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.2.0
[9.2.0]: https://https://github.com/internetguru/laravel-user/compare/v9.1.0...v9.2.0
[9.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.1.0
[9.1.0]: https://https://github.com/internetguru/laravel-user/compare/v9.0.0...v9.1.0
[9.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v9.0.0
[9.0.0]: https://https://github.com/internetguru/laravel-user/compare/v8.8.2...v9.0.0
[9.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.8.2
[8.8.2]: https://https://github.com/internetguru/laravel-user/compare/v8.8.1...v8.8.2
[8.8.1]: https://https://github.com/internetguru/laravel-user/compare/v8.8.0...v8.8.1
[8.8.0]: https://https://github.com/internetguru/laravel-user/compare/v8.7.0...v8.8.0
[8.8.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.7.0
[8.7.0]: https://https://github.com/internetguru/laravel-user/compare/v8.6.0...v8.7.0
[8.7.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.6.0
[8.6.0]: https://https://github.com/internetguru/laravel-user/compare/v8.5.0...v8.6.0
[8.6.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.5.0
[8.5.0]: https://https://github.com/internetguru/laravel-user/compare/v8.4.0...v8.5.0
[8.5.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.4.0
[8.4.0]: https://https://github.com/internetguru/laravel-user/compare/v8.3.0...v8.4.0
[8.4.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.3.0
[8.3.0]: https://https://github.com/internetguru/laravel-user/compare/v8.2.2...v8.3.0
[8.3.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.2.2
[8.2.2]: https://https://github.com/internetguru/laravel-user/compare/v8.2.1...v8.2.2
[8.2.1]: https://https://github.com/internetguru/laravel-user/compare/v8.2.0...v8.2.1
[8.2.0]: https://https://github.com/internetguru/laravel-user/compare/v8.1.0...v8.2.0
[8.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.1.0
[8.1.0]: https://https://github.com/internetguru/laravel-user/compare/v8.0.0...v8.1.0
[8.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v8.0.0
[8.0.0]: https://https://github.com/internetguru/laravel-user/compare/v7.14.0...v8.0.0
[8.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.14.0
[7.14.0]: https://https://github.com/internetguru/laravel-user/compare/v7.13.3...v7.14.0
[7.14.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.13.3
[7.13.3]: https://https://github.com/internetguru/laravel-user/compare/v7.13.2...v7.13.3
[7.13.2]: https://https://github.com/internetguru/laravel-user/compare/v7.13.1...v7.13.2
[7.13.1]: https://https://github.com/internetguru/laravel-user/compare/v7.13.0...v7.13.1
[7.13.0]: https://https://github.com/internetguru/laravel-user/compare/v7.12.0...v7.13.0
[7.13.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.12.0
[7.12.0]: https://https://github.com/internetguru/laravel-user/compare/v7.11.2...v7.12.0
[7.12.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.11.2
[7.11.2]: https://https://github.com/internetguru/laravel-user/compare/v7.11.1...v7.11.2
[7.11.1]: https://https://github.com/internetguru/laravel-user/compare/v7.11.0...v7.11.1
[7.11.0]: https://https://github.com/internetguru/laravel-user/compare/v7.10.1...v7.11.0
[7.11.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.10.1
[7.10.1]: https://https://github.com/internetguru/laravel-user/compare/v7.10.0...v7.10.1
[7.10.0]: https://https://github.com/internetguru/laravel-user/compare/v7.9.0...v7.10.0
[7.10.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.9.0
[7.9.0]: https://https://github.com/internetguru/laravel-user/compare/v7.8.0...v7.9.0
[7.9.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.8.0
[7.8.0]: https://https://github.com/internetguru/laravel-user/compare/v7.7.3...v7.8.0
[7.8.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.7.3
[7.7.3]: https://https://github.com/internetguru/laravel-user/compare/v7.7.2...v7.7.3
[7.7.2]: https://https://github.com/internetguru/laravel-user/compare/v7.7.1...v7.7.2
[7.7.1]: https://https://github.com/internetguru/laravel-user/compare/v7.7.0...v7.7.1
[7.7.0]: https://https://github.com/internetguru/laravel-user/compare/v7.6.0...v7.7.0
[7.7.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.6.0
[7.6.0]: https://https://github.com/internetguru/laravel-user/compare/v7.5.2...v7.6.0
[7.6.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.5.2
[7.5.2]: https://https://github.com/internetguru/laravel-user/compare/v7.5.1...v7.5.2
[7.5.1]: https://https://github.com/internetguru/laravel-user/compare/v7.5.0...v7.5.1
[7.5.0]: https://https://github.com/internetguru/laravel-user/compare/v7.4.0...v7.5.0
[7.5.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.4.0
[7.4.0]: https://https://github.com/internetguru/laravel-user/compare/v7.3.2...v7.4.0
[7.4.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.3.2
[7.3.2]: https://https://github.com/internetguru/laravel-user/compare/v7.3.1...v7.3.2
[7.3.1]: https://https://github.com/internetguru/laravel-user/compare/v7.3.0...v7.3.1
[7.3.0]: https://https://github.com/internetguru/laravel-user/compare/v7.2.1...v7.3.0
[7.3.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.2.1
[7.2.1]: https://https://github.com/internetguru/laravel-user/compare/v7.2.0...v7.2.1
[7.2.0]: https://https://github.com/internetguru/laravel-user/compare/v7.1.0...v7.2.0
[7.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.1.0
[7.1.0]: https://https://github.com/internetguru/laravel-user/compare/v7.0.2...v7.1.0
[7.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v7.0.2
[7.0.2]: https://https://github.com/internetguru/laravel-user/compare/v7.0.1...v7.0.2
[7.0.1]: https://https://github.com/internetguru/laravel-user/compare/v7.0.0...v7.0.1
[7.0.0]: https://https://github.com/internetguru/laravel-user/compare/v6.7.2...v7.0.0
[7.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v6.7.2
[6.7.2]: https://https://github.com/internetguru/laravel-user/compare/v6.7.1...v6.7.2
[6.7.1]: https://https://github.com/internetguru/laravel-user/compare/v6.7.0...v6.7.1
[6.7.0]: https://https://github.com/internetguru/laravel-user/compare/v6.6.3...v6.7.0
[6.7.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v6.6.3
[6.6.3]: https://https://github.com/internetguru/laravel-user/compare/v6.6.2...v6.6.3
[6.6.2]: https://https://github.com/internetguru/laravel-user/compare/v6.6.1...v6.6.2
[6.6.1]: https://https://github.com/internetguru/laravel-user/compare/v6.6.0...v6.6.1
[6.6.0]: https://https://github.com/internetguru/laravel-user/compare/v6.5.0...v6.6.0
[6.6.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v6.5.0
[6.5.0]: https://https://github.com/internetguru/laravel-user/compare/v6.4.7...v6.5.0
[6.5.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v6.4.7
[6.4.7]: https://https://github.com/internetguru/laravel-user/compare/v6.4.6...v6.4.7
[6.4.6]: https://https://github.com/internetguru/laravel-user/compare/v6.4.5...v6.4.6
[6.4.5]: https://https://github.com/internetguru/laravel-user/compare/v6.4.4...v6.4.5
[6.4.4]: https://https://github.com/internetguru/laravel-user/compare/v6.4.3...v6.4.4
[6.4.3]: https://https://github.com/internetguru/laravel-user/compare/v6.4.2...v6.4.3
[6.4.2]: https://https://github.com/internetguru/laravel-user/compare/v6.4.1...v6.4.2
[6.4.1]: https://https://github.com/internetguru/laravel-user/compare/v6.4.0...v6.4.1
[6.4.0]: https://https://github.com/internetguru/laravel-user/compare/v6.3.0...v6.4.0
[6.4.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v6.3.0
[6.3.0]: https://https://github.com/internetguru/laravel-user/compare/v6.2.6...v6.3.0
[6.3.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v6.2.6
[6.2.6]: https://https://github.com/internetguru/laravel-user/compare/v6.2.5...v6.2.6
[6.2.5]: https://https://github.com/internetguru/laravel-user/compare/v6.2.4...v6.2.5
[6.2.4]: https://https://github.com/internetguru/laravel-user/compare/v6.2.3...v6.2.4
[6.2.3]: https://https://github.com/internetguru/laravel-user/compare/v6.2.2...v6.2.3
[6.2.2]: https://https://github.com/internetguru/laravel-user/compare/v6.2.1...v6.2.2
[6.2.1]: https://https://github.com/internetguru/laravel-user/compare/v6.2.0...v6.2.1
[6.2.0]: https://https://github.com/internetguru/laravel-user/compare/v6.1.4...v6.2.0
[6.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v6.1.4
[6.1.4]: https://https://github.com/internetguru/laravel-user/compare/v6.1.3...v6.1.4
[6.1.3]: https://https://github.com/internetguru/laravel-user/compare/v6.1.2...v6.1.3
[6.1.2]: https://https://github.com/internetguru/laravel-user/compare/v6.1.1...v6.1.2
[6.1.1]: https://https://github.com/internetguru/laravel-user/compare/v6.1.0...v6.1.1
[6.1.0]: https://https://github.com/internetguru/laravel-user/compare/v6.0.1...v6.1.0
[6.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v6.0.1
[6.0.1]: https://https://github.com/internetguru/laravel-user/compare/v6.0.0...v6.0.1
[6.0.0]: https://https://github.com/internetguru/laravel-user/compare/v5.3.1...v6.0.0
[6.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v5.3.1
[5.3.1]: https://https://github.com/internetguru/laravel-user/compare/v5.3.0...v5.3.1
[5.3.0]: https://https://github.com/internetguru/laravel-user/compare/v5.2.1...v5.3.0
[5.3.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v5.2.1
[5.2.1]: https://https://github.com/internetguru/laravel-user/compare/v5.2.0...v5.2.1
[5.2.0]: https://https://github.com/internetguru/laravel-user/compare/v5.1.2...v5.2.0
[5.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v5.1.2
[5.1.2]: https://https://github.com/internetguru/laravel-user/compare/v5.1.1...v5.1.2
[5.1.1]: https://https://github.com/internetguru/laravel-user/compare/v5.1.0...v5.1.1
[5.1.0]: https://https://github.com/internetguru/laravel-user/compare/v5.0.0...v5.1.0
[5.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v5.0.0
[5.0.0]: https://https://github.com/internetguru/laravel-user/compare/v4.2.11...v5.0.0
[5.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v4.2.11
[4.2.11]: https://https://github.com/internetguru/laravel-user/compare/v4.2.10...v4.2.11
[4.2.10]: https://https://github.com/internetguru/laravel-user/compare/v4.2.9...v4.2.10
[4.2.9]: https://https://github.com/internetguru/laravel-user/compare/v4.2.8...v4.2.9
[4.2.8]: https://https://github.com/internetguru/laravel-user/compare/v4.2.7...v4.2.8
[4.2.7]: https://https://github.com/internetguru/laravel-user/compare/v4.2.6...v4.2.7
[4.2.6]: https://https://github.com/internetguru/laravel-user/compare/v4.2.5...v4.2.6
[4.2.5]: https://https://github.com/internetguru/laravel-user/compare/v4.2.4...v4.2.5
[4.2.4]: https://https://github.com/internetguru/laravel-user/compare/v4.2.3...v4.2.4
[4.2.3]: https://https://github.com/internetguru/laravel-user/compare/v4.2.2...v4.2.3
[4.2.2]: https://https://github.com/internetguru/laravel-user/compare/v4.2.1...v4.2.2
[4.2.1]: https://https://github.com/internetguru/laravel-user/compare/v4.2.0...v4.2.1
[4.2.0]: https://https://github.com/internetguru/laravel-user/compare/v4.1.8...v4.2.0
[4.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v4.1.8
[4.1.8]: https://https://github.com/internetguru/laravel-user/compare/v4.1.7...v4.1.8
[4.1.7]: https://https://github.com/internetguru/laravel-user/compare/v4.1.6...v4.1.7
[4.1.6]: https://https://github.com/internetguru/laravel-user/compare/v4.1.5...v4.1.6
[4.1.5]: https://https://github.com/internetguru/laravel-user/compare/v4.1.4...v4.1.5
[4.1.4]: https://https://github.com/internetguru/laravel-user/compare/v4.1.3...v4.1.4
[4.1.3]: https://https://github.com/internetguru/laravel-user/compare/v4.1.2...v4.1.3
[4.1.2]: https://https://github.com/internetguru/laravel-user/compare/v4.1.1...v4.1.2
[4.1.1]: https://https://github.com/internetguru/laravel-user/compare/v4.1.0...v4.1.1
[4.1.0]: https://https://github.com/internetguru/laravel-user/compare/v4.0.0...v4.1.0
[4.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v4.0.0
[4.0.0]: https://https://github.com/internetguru/laravel-user/compare/v3.0.0...v4.0.0
[4.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v3.0.0
[3.0.0]: https://https://github.com/internetguru/laravel-user/compare/v2.9.6...v3.0.0
[3.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.9.6
[2.9.6]: https://https://github.com/internetguru/laravel-user/compare/v2.9.5...v2.9.6
[2.9.5]: https://https://github.com/internetguru/laravel-user/compare/v2.9.4...v2.9.5
[2.9.4]: https://https://github.com/internetguru/laravel-user/compare/v2.9.3...v2.9.4
[2.9.3]: https://https://github.com/internetguru/laravel-user/compare/v2.9.2...v2.9.3
[2.9.2]: https://https://github.com/internetguru/laravel-user/compare/v2.9.1...v2.9.2
[2.9.1]: https://https://github.com/internetguru/laravel-user/compare/v2.9.0...v2.9.1
[2.9.0]: https://https://github.com/internetguru/laravel-user/compare/v2.8.1...v2.9.0
[2.9.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.8.1
[2.8.1]: https://https://github.com/internetguru/laravel-user/compare/v2.8.0...v2.8.1
[2.8.0]: https://https://github.com/internetguru/laravel-user/compare/v2.7.0...v2.8.0
[2.8.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.7.0
[2.7.0]: https://https://github.com/internetguru/laravel-user/compare/v2.6.0...v2.7.0
[2.7.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.6.0
[2.6.0]: https://https://github.com/internetguru/laravel-user/compare/v2.5.10...v2.6.0
[2.6.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.5.10
[2.5.10]: https://https://github.com/internetguru/laravel-user/compare/v2.5.9...v2.5.10
[2.5.9]: https://https://github.com/internetguru/laravel-user/compare/v2.5.8...v2.5.9
[2.5.8]: https://https://github.com/internetguru/laravel-user/compare/v2.5.7...v2.5.8
[2.5.7]: https://https://github.com/internetguru/laravel-user/compare/v2.5.6...v2.5.7
[2.5.6]: https://https://github.com/internetguru/laravel-user/compare/v2.5.5...v2.5.6
[2.5.5]: https://https://github.com/internetguru/laravel-user/compare/v2.5.4...v2.5.5
[2.5.4]: https://https://github.com/internetguru/laravel-user/compare/v2.5.3...v2.5.4
[2.5.3]: https://https://github.com/internetguru/laravel-user/compare/v2.5.2...v2.5.3
[2.5.2]: https://https://github.com/internetguru/laravel-user/compare/v2.5.1...v2.5.2
[2.5.1]: https://https://github.com/internetguru/laravel-user/compare/v2.5.0...v2.5.1
[2.5.0]: https://https://github.com/internetguru/laravel-user/compare/v2.4.5...v2.5.0
[2.5.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.4.5
[2.4.5]: https://https://github.com/internetguru/laravel-user/compare/v2.4.4...v2.4.5
[2.4.4]: https://https://github.com/internetguru/laravel-user/compare/v2.4.3...v2.4.4
[2.4.3]: https://https://github.com/internetguru/laravel-user/compare/v2.4.2...v2.4.3
[2.4.2]: https://https://github.com/internetguru/laravel-user/compare/v2.4.1...v2.4.2
[2.4.1]: https://https://github.com/internetguru/laravel-user/compare/v2.4.0...v2.4.1
[2.4.0]: https://https://github.com/internetguru/laravel-user/compare/v2.3.4...v2.4.0
[2.4.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.3.4
[2.3.4]: https://https://github.com/internetguru/laravel-user/compare/v2.3.3...v2.3.4
[2.3.3]: https://https://github.com/internetguru/laravel-user/compare/v2.3.2...v2.3.3
[2.3.2]: https://https://github.com/internetguru/laravel-user/compare/v2.3.1...v2.3.2
[2.3.1]: https://https://github.com/internetguru/laravel-user/compare/v2.3.0...v2.3.1
[2.3.0]: https://https://github.com/internetguru/laravel-user/compare/v2.2.5...v2.3.0
[2.3.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.2.5
[2.2.5]: https://https://github.com/internetguru/laravel-user/compare/v2.2.4...v2.2.5
[2.2.4]: https://https://github.com/internetguru/laravel-user/compare/v2.2.3...v2.2.4
[2.2.3]: https://https://github.com/internetguru/laravel-user/compare/v2.2.2...v2.2.3
[2.2.2]: https://https://github.com/internetguru/laravel-user/compare/v2.2.1...v2.2.2
[2.2.1]: https://https://github.com/internetguru/laravel-user/compare/v2.2.0...v2.2.1
[2.2.0]: https://https://github.com/internetguru/laravel-user/compare/v2.1.1...v2.2.0
[2.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.1.1
[2.1.1]: https://https://github.com/internetguru/laravel-user/compare/v2.1.0...v2.1.1
[2.1.0]: https://https://github.com/internetguru/laravel-user/compare/v2.0.6...v2.1.0
[2.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v2.0.6
[2.0.6]: https://https://github.com/internetguru/laravel-user/compare/v2.0.5...v2.0.6
[2.0.5]: https://https://github.com/internetguru/laravel-user/compare/v2.0.4...v2.0.5
[2.0.4]: https://https://github.com/internetguru/laravel-user/compare/v2.0.3...v2.0.4
[2.0.3]: https://https://github.com/internetguru/laravel-user/compare/v2.0.2...v2.0.3
[2.0.2]: https://https://github.com/internetguru/laravel-user/compare/v2.0.1...v2.0.2
[2.0.1]: https://https://github.com/internetguru/laravel-user/compare/v2.0.0...v2.0.1
[2.0.0]: https://https://github.com/internetguru/laravel-user/compare/v1.0.0...v2.0.0
[2.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v1.0.0
[1.0.0]: https://https://github.com/internetguru/laravel-user/compare/v0.16.1...v1.0.0
[1.0.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.16.1
[0.16.1]: https://https://github.com/internetguru/laravel-user/compare/v0.16.0...v0.16.1
[0.16.0]: https://https://github.com/internetguru/laravel-user/compare/v0.15.1...v0.16.0
[0.16.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.15.1
[0.15.1]: https://https://github.com/internetguru/laravel-user/compare/v0.15.0...v0.15.1
[0.15.0]: https://https://github.com/internetguru/laravel-user/compare/v0.14.1...v0.15.0
[0.15.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.14.1
[0.14.1]: https://https://github.com/internetguru/laravel-user/compare/v0.14.0...v0.14.1
[0.14.0]: https://https://github.com/internetguru/laravel-user/compare/v0.13.0...v0.14.0
[0.14.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.13.0
[0.13.0]: https://https://github.com/internetguru/laravel-user/compare/v0.12.3...v0.13.0
[0.13.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.12.3
[0.12.3]: https://https://github.com/internetguru/laravel-user/compare/v0.12.2...v0.12.3
[0.12.2]: https://https://github.com/internetguru/laravel-user/compare/v0.12.1...v0.12.2
[0.12.1]: https://https://github.com/internetguru/laravel-user/compare/v0.12.0...v0.12.1
[0.12.0]: https://https://github.com/internetguru/laravel-user/compare/v0.11.0...v0.12.0
[0.12.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.11.0
[0.11.0]: https://https://github.com/internetguru/laravel-user/compare/v0.10.6...v0.11.0
[0.11.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.10.6
[0.10.6]: https://https://github.com/internetguru/laravel-user/compare/v0.10.5...v0.10.6
[0.10.5]: https://https://github.com/internetguru/laravel-user/compare/v0.10.4...v0.10.5
[0.10.4]: https://https://github.com/internetguru/laravel-user/compare/v0.10.3...v0.10.4
[0.10.3]: https://https://github.com/internetguru/laravel-user/compare/v0.10.2...v0.10.3
[0.10.2]: https://https://github.com/internetguru/laravel-user/compare/v0.10.1...v0.10.2
[0.10.1]: https://https://github.com/internetguru/laravel-user/compare/v0.10.0...v0.10.1
[0.10.0]: https://https://github.com/internetguru/laravel-user/compare/v0.9.1...v0.10.0
[0.10.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.9.1
[0.9.1]: https://https://github.com/internetguru/laravel-user/compare/v0.9.0...v0.9.1
[0.9.0]: https://https://github.com/internetguru/laravel-user/compare/v0.8.0...v0.9.0
[0.9.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.8.0
[0.8.0]: https://https://github.com/internetguru/laravel-user/compare/v0.7.0...v0.8.0
[0.8.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.7.0
[0.7.0]: https://https://github.com/internetguru/laravel-user/compare/v0.6.0...v0.7.0
[0.7.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.6.0
[0.6.0]: https://https://github.com/internetguru/laravel-user/compare/v0.5.0...v0.6.0
[0.6.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.5.0
[0.5.0]: https://https://github.com/internetguru/laravel-user/compare/v0.4.5...v0.5.0
[0.5.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.4.5
[0.4.5]: https://https://github.com/internetguru/laravel-user/compare/v0.4.4...v0.4.5
[0.4.4]: https://https://github.com/internetguru/laravel-user/compare/v0.4.3...v0.4.4
[0.4.3]: https://https://github.com/internetguru/laravel-user/compare/v0.4.2...v0.4.3
[0.4.2]: https://https://github.com/internetguru/laravel-user/compare/v0.4.1...v0.4.2
[0.4.1]: https://https://github.com/internetguru/laravel-user/compare/v0.4.0...v0.4.1
[0.4.0]: https://https://github.com/internetguru/laravel-user/compare/v0.3.0...v0.4.0
[0.4.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.3.0
[0.3.0]: https://https://github.com/internetguru/laravel-user/compare/v0.2.5...v0.3.0
[0.3.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.2.5
[0.2.5]: https://https://github.com/internetguru/laravel-user/compare/v0.2.4...v0.2.5
[0.2.4]: https://https://github.com/internetguru/laravel-user/compare/v0.2.3...v0.2.4
[0.2.3]: https://https://github.com/internetguru/laravel-user/compare/v0.2.2...v0.2.3
[0.2.2]: https://https://github.com/internetguru/laravel-user/compare/v0.2.1...v0.2.2
[0.2.1]: https://https://github.com/internetguru/laravel-user/compare/v0.2.0...v0.2.1
[0.2.0]: https://https://github.com/internetguru/laravel-user/compare/v0.1.2...v0.2.0
[0.2.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.1.2
[0.1.0]: https://https://github.com/internetguru/laravel-user/compare/v0.0.0...v0.1.0
[0.1.0-rc.1]: https://github.com/internetguru/laravel-user/releases/tag/v0.0.0
[0.1.2]: https://https://github.com/internetguru/laravel-user/compare/v0.1.1...v0.1.2
[0.1.1]: https://https://github.com/internetguru/laravel-user/compare/v0.1.0...v0.1.1
[0.1.0]: https://https://github.com/internetguru/laravel-socialite/compare/v0.0.0...v0.1.0
[0.1.0-rc.1]: https://github.com/internetguru/laravel-socialite/releases/tag/v0.0.0
[0.0.0]: git log v0.0.0
