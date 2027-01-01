# Internet Guru Laravel User

Internet Guru Laravel User is a library that provides seamless integration with various social authentication providers. It stores the user's social identity in the database and allows the user to link multiple social identities to a single account. It also provides PIN-based login via email and a full user management UI.

| Branch  | Status | Code Coverage |
| :------------- | :------------- | :------------- |
| Main | ![tests](https://github.com/internetguru/laravel-user/actions/workflows/test.yml/badge.svg?branch=main) | ![coverage](https://raw.githubusercontent.com/internetguru/laravel-user/refs/heads/badges/main-coverage.svg) |

## Table of Contents

- [Features and Terminology](#features-and-terminology)
- [Sign-in and Sessions](#sign-in-and-sessions)
- [Installation](#installation)
- [Configuration](#configuration)
- [Roles](#roles)
- [Socialite Providers](#socialite-providers)
- [Demo Mode](#demo-mode)
- [Safe Mode](#safe-mode)
- [PIN Login](#pin-login)
- [Language and Locale](#language-and-locale)
- [User Management](#user-management)
- [User Keys](#user-keys)
- [Blade Components](#blade-components)
- [Add to Home Screen](#add-to-home-screen)
- [User Preferences](#user-preferences)
- [Association History](#association-history)
- [User Policy](#user-policy)
- [Roles and Permissions Page](#roles-and-permissions-page)
- [Invitations and Requests](#invitations-and-requests)
- [Instance Roles](#instance-roles)
- [IgUserSeeder](#iguserseeder)
- [Publishing](#publishing)
- [Shared Tests](#shared-tests)
- [License & Commercial Terms](#license--commercial-terms)

## Features and Terminology

- **Account** – application user account.
- **Identity** – provider & provider_user_id.
- **Register** – create a new account with a new identity linked to it.
- **Connect** – link a new identity to the current account.
- **Disconnect** – unlink an existing identity from the current account.
- **Transfer** – unlink an existing identity from one account and link it to the current one.
- **Automatic account** – an account created programmatically, e.g. during data import, that has never been logged into; `created_by` equals its own `id` and `logged_at` is `null`.

## Sign-in and Sessions

**Accounts never have a password.** People sign in with a PIN sent by email, Google or Seznam, and the `users` table has no `password` column. Laravel binds the remember-me cookie to `getAuthPassword()` and recalls it only when that is a string, so `User::getAuthPassword()` returns an empty string; an application must not override it.

Every sign-in keeps the person signed in on that device; there is no "remember me" choice.

- **Session.** A sign-in starts a session, which ends when the browser closes (`session.expire_on_close`) or after 2 hours without a request (`session.lifetime` 120); the package requires both. Ending the session does not sign anyone out, managers and admins included: the remembered sign-in below takes over.
- **Remembered sign-in.** Every sign-in also sets the `remember_web_…` cookie, holding the account id, its `remember_token` and a hash of the empty password. On the first request after the session ended, Laravel matches the cookie against `users.remember_token` and signs the person in again without asking.
- **400 days, renewed on use.** The cookie lasts 576 000 minutes (400 days, also the longest a browser keeps a cookie). Laravel sets it only at sign-in; the package's `KeepRememberedSignIn` middleware, appended to the `web` group, sets it again with a fresh 400 days whenever it signs someone in from it, so only a device unused for 400 days has to sign in again.
- **What ends it.** "Sign out" ends only the device it is used on. "Sign out everywhere except this device" on the user detail replaces the account's `remember_token`, which ends every other device on its next request, also one in use: each session keeps a hash of the token it started with and the `EndRevokedSignIn` middleware compares them before the routes' own auth checks; a session without the hash, from before the update, has to return by its remember-me cookie. Laravel's `auth()->logout()` called by an application replaces the token too, so it signs the account out everywhere. Also deleting the cookie, for example by clearing site data.
- **Devices.** The user detail lists to the account's owner, and nobody else, the browsers the account is signed in on: the browser and system as the user agent claims them, the IP address, the last activity (recorded at most every 5 minutes) and the sign-in. A device is told by the `ig_device` cookie and kept in `user_device_sessions` until it signs out or is not used for 400 days (pruned daily; the scheduler must run). A device signed in before the update appears when it is next used; until then the button, inactive without another device listed, does not count it. One device alone cannot be signed out from elsewhere, as all share one token.
- **Demo.** In a demo application (`app.demo`) everyone shares the accounts, so devices are neither listed nor signed out.
- **Notice.** A browser whose cookie no longer matches, for example after signing out on another device, is told on the first page that shows messages that it was signed out on this device for security reasons, with a link to sign in again. The notice is a `warning` toast of laravel-common's `<livewire:ig-messages />` (10.7 or later); the middleware removes the cookie only once a page contains the notice, so it appears once and survives redirects and pages without messages. An expired cookie is no longer sent by the browser, so it gets no notice. Neither does a cookie this application cannot read or one naming a user it does not have, such as another application's on the same host or a deleted user's; it is left alone.
- **Ids from before version 10.** A session or cookie naming a numeric id from before accounts were keyed by a uuid still signs in through `user_legacy_ids`, and is rewritten to the uuid on that request (see [User Keys](#user-keys)).

## Installation

1. Install the package via Composer:

    ```sh
    composer require internetguru/laravel-user
    ```

2. Run the migrations; the package loads its own:

    ```sh
    php artisan migrate
    ```

3. Set required session configuration in `config/session.php`:

    ```php
    'expire_on_close' => true,
    'lifetime' => 120,
    ```

    The service provider throws an exception in debug mode or logs a warning in production if these values are not set correctly.

## Configuration

### Environment Variables

| Variable | Default | Description |
|---|---|---|
| `GOOGLE_CLIENT_ID` | — | Google OAuth client ID |
| `GOOGLE_CLIENT_SECRET` | — | Google OAuth client secret |
| `GOOGLE_REDIRECT_URI` | — | Google OAuth redirect URI |
| `SEZNAM_CLIENT_ID` | — | Seznam OAuth client ID |
| `SEZNAM_CLIENT_SECRET` | — | Seznam OAuth client secret |
| `SEZNAM_REDIRECT_URI` | — | Seznam OAuth redirect URI |
| `AUTH_LOGIN_ENABLED` | `true` | Set to `false` to disable login — all login entry points return 404 |
| `AUTH_DEMO` | `false` | Enable demo login — no password, user selected from list |
| `AUTH_PIN_EMAIL_LIMIT` | `10` | PIN emails one visitor's IP address may have sent in an hour, to any addresses together; `0` for no limit |
| `AUTH_PIN_LOOKUP_LIMIT` | `10` | Emails one visitor's IP address may try in the sign-in form in an hour, known or not (the `pin-login-lookup` budget of laravel-common); `0` for no limit |
| `AUTH_PIN_FAILED_LIMIT` | `30` | Wrong PINs from all visitors together in an hour before the [shared limit](#shared-limit-on-wrong-pins) is reached; `0` for no limit |
| `AUTH_PIN_SENT_LIMIT` | three times `AUTH_PIN_EMAIL_LIMIT`, at least `30` | PIN emails to all visitors together in an hour before the send form asks for a [higher reCAPTCHA score](#shared-limits-on-pin-emails); `0` for no limit |
| `AUTH_PIN_SENT_NEW_LIMIT` | three times `AUTH_PIN_EMAIL_LIMIT`, at least `30` | PIN emails to addresses without an account in an hour before [no account can be opened by PIN](#shared-limits-on-pin-emails); `0` for no limit |
| `AUTH_REFUSE_TEMPORARY_EMAILS` | `true` | Refuse opening an account with a [temporary email](#temporary-emails); `false` allows it |
| `AUTH_MERGE_ENABLED` | `false` | Set to `true` to allow merging user accounts |
| `AUTH_MERGE_INLINE_LIMIT` | `100` | Up to this many merge candidates are embedded in the user detail and filtered in the browser; above it the picker searches the server |
| `AUTH_SYSTEM_NOTICE_ROLE` | `operator` | Lowest role that sees the system notice install hint; unknown value hides it for everyone |
| `AUTH_INVITATION_MAX_ROLE` | `supervisor` | The highest role an [invitation to the application](#invitations-and-requests) may carry |
| `AUTH_ROLE_REQUESTS_ENABLED` | `false` | Set to `true` to let signed-in users [ask for a role](#invitations-and-requests) in the application |
| `AUTH_INSTANCES_ENABLED` | `false` | Set to `true` to turn on [roles held in an instance](#instance-roles) |
| `AUTH_INSTANCE_INVITATION_MAX_ROLE` | `supervisor` | The highest role an invitation to an instance may carry, never above the inviter's own |
| `AUTH_INSTANCE_INVITATION_DAYS` | `7` | How many days an invitation link works |
| `AUTH_INSTANCE_INVITATION_RECIPIENT_LIMIT` | `3` | Invitations one address may get in a day, from all instances together; `0` for no limit |
| `AUTH_INSTANCE_INVITATION_INSTANCE_LIMIT` | `20` | Invitations one instance may send in a day; `0` for no limit |
| `AUTH_INSTANCE_REQUEST_MAX_WAITING` | `3` | Requests to join one user may have waiting at a time; `0` for no limit |
| `AUTH_INSTANCE_REQUEST_DAYS` | `30` | How many days a request to join waits before it expires |
| `AUTH_INSTANCE_REQUEST_RETRY_DAYS` | `7` | How many days after a declined request the user may ask to join the same instance again |
| `AUTH_INSTANCE_PRUNE_DAYS` | `30` | How many days settled invitations and requests are kept; `0` keeps them |
| `LANG_DOMAINS` | `""` | Comma-separated `lang:domain` pairs, e.g. `cs:example.cz,da:example.dk` |

### Disabling a Provider

Set `enabled` to `false` in `config/services.php` for any provider to hide it from all login/connect buttons:

```php
'google' => [
    'enabled' => false,
    ...
],
```

## Roles

The package ships with a five-level `Role` enum. Applications can override `User::roles()` to return a custom enum.

| Role | Level | Icon |
|---|---|---|
| `CUSTOMER` | 10 | `fa-user` |
| `OPERATOR` | 20 | `fa-user-nurse` |
| `SUPERVISOR` | 30 | `fa-user-shield` |
| `MANAGER` | 40 | `fa-user-tie` |
| `ADMIN` | 50 | `fa-user-gear` |

Each case exposes `level()`, `icon()`, and `translation()` methods.

`Role` implements laravel-common's `HasLabel`, so `$role->toLabelHtml()` gives the role as a label:
its name in plain text on white, with its own icon in place of the dot. Each role takes a color of its own
from the palette the roles share, turned by the enum's `labelPaletteSeed()`. A custom roles enum wanting the same should implement `HasLabel` and use `RendersLabel`; one that does not is shown as plain text.

The user list shows the role through `formatUserRoleLabel`; `formatUserRole` stays plain text, which
is what the column sorts on and what an exported cell holds. `formatUserRoleLabelSlim` gives the same
label with the padding cut down, for a role read inside a line of text - the user menu, above all.

### Dynamic Role Checks

The `User` model provides magic `is{Role}()` and `is{Role}Plus()` methods based on the configured roles enum:

```php
$user->isAdmin();         // true if role === ADMIN
$user->isManagerPlus();   // true if role level >= MANAGER level
$user->isOperatorPlus();  // true if role level >= OPERATOR level
```

### Role Helpers

```php
User::roles()::cases();        // all Role cases
User::publicRolesArray();      // all cases except ADMIN
User::roleOptions();           // [['id' => 'manager', 'name' => 'Manager'], ...]
```

## Socialite Providers

Built-in providers: **Google** and **Seznam**. Any other Socialite-compatible provider can be added by the application.

The `socialite.action` route accepts a `provider` and an `action`: `login`, `loginAndConnect`, `register`, `connect`, or `disconnect`. Use `socialite.callback` for the OAuth return URL. A sign-in finishes only in the browser session that started it, so the session cookie must be `SameSite=Lax` (Laravel's default); when returning through `oauth.internetguru.io`, update the gateway before the application.

### Routes

| Route name | URI | Description |
|---|---|---|
| `login` | GET `/login` | Unified login page |
| `logout` | GET `/logout` | Log out |
| `pin-login.form` | POST `/pin-login/send` | Send PIN email — limited by `AUTH_PIN_EMAIL_LIMIT` and `AUTH_PIN_LOOKUP_LIMIT` |
| `pin-login.verify` | GET `/pin-login/verify` | Show PIN entry form |
| `pin-login.verify.submit` | POST `/pin-login/verify` | Verify PIN — throttled: 5 per 10 minutes |
| `socialite.action` | GET `/socialite/{provider}/{action}` | Redirect to provider |
| `socialite.callback` | GET `/socialite/{provider}/{action}/callback` | Handle provider callback |
| `users.index` | GET `/users` | User list — managers and above |
| `users.show` | GET `/users/{user}` | User detail |
| `users.update` | POST `/users/{user}` | Update name, email, phone, or role |
| `users.merge-candidates` | GET `/users/{user}/merge-candidates` | JSON search over the accounts this user may be merged with, `?q=` terms, one row over what the picker lists |

### Usage Examples

```blade
{{-- Socialite login/register/connect buttons --}}
<x-ig-user::buttons action="login" />
<x-ig-user::buttons action="register" />
<x-ig-user::buttons action="connect" />

{{-- Direct disconnect link --}}
<a href="{{ route('socialite.action', [
    'provider' => InternetGuru\LaravelUser\Enums\Provider::GOOGLE,
    'action' => InternetGuru\LaravelUser\Enums\ProviderAction::DISCONNECT,
]) }}">Disconnect Google</a>
```

## Disabling Login

Set `AUTH_LOGIN_ENABLED=false` to close all ways in — `/login`, `/register`, `/pin-login`, the PIN endpoints and socialite `login`/`register` all return 404. Routes stay registered, so `route('login')` keeps resolving in host apps and views.

```env
AUTH_LOGIN_ENABLED=false
```

Logout, the `users` routes and socialite `connect`/`disconnect` remain available, so already authenticated sessions keep working. The `x-ig-user::user-menu` component hides its login link.

## Demo Mode

Set `AUTH_DEMO=true` to enable demo login. The login page switches to `login-demo` view, which lists all non-automatic users sorted by role from highest to lowest for one-click login — no password required. Useful for staging environments.

```env
AUTH_DEMO=true
```

The list is provided by `User::getDemoUsers()`, which returns all non-automatic users sorted by role level descending.

## Safe Mode

While laravel-common's safe mode is on, whatever the role:

- **No new accounts**, by PIN, provider or invitation. The sign-in form grays out the checkbox and says why in a tooltip. An automatic account, such as one made by a guest order, is still created but cannot be signed in to for the first time.
- **Existing users sign in as usual** and stay remembered. Entering the PIN always needs reCAPTCHA. Signing in with a provider that is not linked yet works, but does not link it.
- **Paused**, with the controls grayed out and the reason in a tooltip: editing an account (name, email, phone, role), merging and splitting, linking and unlinking providers, sending and accepting invitations, asking for a role and approving it, changing a member's role. An invitation still expires on its day.
- **Still possible, for recovery:** revoking an invitation, declining a request, removing a member, disabling an account.

The pause covers this package's routes. An application changing accounts on a route of its own adds `PauseInSafeMode` to it:

```php
Route::post('/profile', ...)->middleware(\InternetGuru\LaravelUser\Http\Middleware\PauseInSafeMode::class);
```

## PIN Login

PIN login allows users to authenticate with an 8-digit PIN sent to their email address. The PIN is prefixed with `IG-` in the UI, for example `IG-1234-5678`.

### Flow

1. User submits their email on the unified `/login` page.
2. The server sends a PIN email and redirects to `/pin-login/verify`. The address stays in the session, never in a URL, and the email carries no link; without it in the session, the verify page redirects to `/login`.
3. User enters the PIN in the 8-box input; a hidden field assembles the full value.
4. On success, the user is logged in and redirected.

### Settings

| Setting | Value |
|---|---|
| PIN lifetime | 10 minutes |
| Resend throttle | 1 minute |
| Verify throttle | 5 attempts per 10 minutes from one IP address, or one /64 network on IPv6 |
| Wrong tries | The PIN is canceled after 5 for its email address, from all IP addresses together |
| PIN emails | 5 an hour to one email address, resends included, on top of `AUTH_PIN_EMAIL_LIMIT` per IP address |
| PIN format | `IG-` prefix + 8-digit numeric code |

The wrong tries and PIN emails of an address are counted in the cache under a lock, so the default cache store must support [atomic locks](https://laravel.com/docs/cache#atomic-locks). With the `database` store, that needs the `cache_locks` table. The `array` store keeps no counts between requests, so it limits nothing.

The limits belong to the address, so someone who knows it can use them up and keep its owner from signing in with a PIN for a while. Offer another sign-in method to people who must not be locked out.

### Shared limit on wrong PINs

Guesses spread over many accounts and IP addresses, for example through proxies, pass the limits above. The `pin-login-failed` budget of laravel-common therefore counts the wrong PINs of all visitors together. Once `AUTH_PIN_FAILED_LIMIT` is reached, verifying a PIN also needs reCAPTCHA until the hour is over. Only a browser that blocks reCAPTCHA cannot verify a PIN meanwhile.

Only tries against a PIN that is still valid count, so one account adds at most 25 an hour.

Reaching the limit logs `Request throttled` once an hour, without a count. To fit the limit to an application, count its `Invalid PIN login attempt` lines per hour, which also include tries against an expired or canceled PIN, and set about three times the busiest normal hour, at most 100. To only log instead, set the mode in the application's `config/ig-common.php`; the keys left out keep their defaults:

```php
'throttle' => [
    'budgets' => [
        'pin-login-failed' => ['mode' => 'log'],
    ],
],
```

An application that overrides the `pin-verify` view must keep the reCAPTCHA field, which `<x-ig::form>` adds by itself.

### Shared limits on PIN emails

A wave of requests from many IP addresses to many mailboxes also passes the limits per address. Two more budgets count the PIN emails of all visitors together, resends included:

- **`pin-login-sent`:** after `AUTH_PIN_SENT_LIMIT` in an hour, the send form needs a reCAPTCHA score 0.2 above `RECAPTCHAV3_SCORE`, at most 0.9. It has no effect where reCAPTCHA is off.
- **`pin-login-sent-new`:** after `AUTH_PIN_SENT_NEW_LIMIT` emails to addresses without an account, no account can be opened by PIN until the hour is over.

The second budget never refuses people with an account, but the first one refuses anybody below the higher score, account or not. If you set `AUTH_PIN_SENT_LIMIT` or `AUTH_PIN_SENT_NEW_LIMIT`, keep it well above `AUTH_PIN_EMAIL_LIMIT`, or one IP address could spend it for everyone. Whoever is refused is told to try later or to use an enabled provider. An email the application sends itself with `sendPinLogin()` counts, but always goes out.

Reaching a limit logs `Request throttled` once an hour. The budgets can be adjusted or set to only log in the same way as `pin-login-failed`; a `limit` of `0` there turns one off too.

### Send Form Options

- **Create a new account if not exists** – when checked, a new account is created for unknown emails.

### reCAPTCHA

The PIN send form is protected by reCAPTCHA v3, more strictly once a [shared limit](#shared-limits-on-pin-emails) is reached, and the PIN entry form once the [shared limit](#shared-limit-on-wrong-pins) is reached. Ensure `laravel-common` reCAPTCHA is configured.

## Language and Locale

The `SetAppLocale` middleware extends laravel-common's [`SetAppLocale`](https://github.com/internetguru/laravel-common#setapplocale-middleware), which picks the locale and serves languages on domains of their own (`LANG_DOMAINS`). Register this one instead of laravel-common's; it is not added to any middleware group automatically.

It adds the signed-in user's language:

- The user's `lang` column comes right after the `?lang=` parameter, ahead of the session.
- Every language the user chooses with `?lang=`, gets on a language domain, or gets from the browser when neither their column nor the session holds one, is saved to their `lang` column.

`ig-user.lang_domains` is deprecated: unless it is set to `null`, it is read instead of `ig-common.lang_domains`; both come from `LANG_DOMAINS`.

## User Management

The package provides a user list at `/users` and a user detail page at `/users/{user}`, built on `laravel-model-browser`. Access is controlled by `UserPolicy`.

Users can update their own `name`, `email`, `phone`, and `role` via POST to `/users/{user}`. Role changes are subject to the `crud` and `setRole` policies.

The user detail is one card with a tab for each part: user information, authentication, [instance roles](#instance-roles), merged accounts, signed-in devices and edit history, each only for those who may see it. The last opened tab is remembered in the browser, and a link opens one by its name: `route('users.show', $user) . '#authentication'` (`information`, `authentication`, `instances`, `merges`, `devices`, `history`).

### Phone Numbers

`users.phone` is stored in E.164 by laravel-common's `E164PhoneCast` and validated with its `Phone` rule, so a number typed without a country code gets the default region's (`IG_PHONE_DEFAULT_REGION`, else the region of `app.locale`). The user detail page shows it as a dial link and prefills the edit field in the international format.

### User Names

The `InternetGuru\LaravelUser\Rules\PersonName` rule validates a name: it starts with a letter or digit, holds at least two letters or digits, and uses only letters, digits, spaces and `. ' -`. The user detail form applies it.

When a provider shares no usable name, and on PIN registration, the name is made of the email by `User::nameFromEmail()`: the local part without a `+tag`, separators turned into spaces, trailing digits dropped, title case, and a period kept after a one- or two-letter word. A result with fewer than two letters or digits gets the domain without its top-level domain appended.

| Email | Name |
| --- | --- |
| `jan.novak85@seznam.cz` | Jan Novak |
| `j.k.rowling@x.com` | J. K. Rowling |
| `x123@seznam.cz` | X123 |
| `1@1.cz` | 11 |

### Merging Accounts

Merging joins several accounts of the same person into one group, so any of them owns the group's records. It is disabled by default; set `AUTH_MERGE_ENABLED=true` to expose the merge and unmerge controls on the user detail page. While disabled, the `merge` gate denies everyone, which hides the section and makes the `users.merge`, `users.unmerge` and `users.merge-candidates` endpoints return 403.

```env
AUTH_MERGE_ENABLED=true
```

A candidate list of at most `User::MERGE_CANDIDATES_SHOWN` accounts is listed straight away, each row with an **Add** button and no search box at all. A longer one is searched by typing: the search matches name and email, accents ignored on both sides (it uses `whereLikeUnaccented` from laravel-model-browser), nothing is listed until something is typed, and a query still matching more accounts than the list holds asks for a narrower one instead of paginating. The candidate list never loads the whole table: while an installation holds at most `AUTH_MERGE_INLINE_LIMIT` candidates they travel with the page and are filtered in the browser, and above that every keystroke searches `users.merge-candidates` instead. An account already in the group keeps its row, greyed out and with its button disabled, so adding one does not pull the rows below it up. The `merge` ability authorizes the picked account again on the way in.

### Temporary Emails

An email of a service that gives out temporary mailboxes, such as Guerrilla Mail, cannot open an account: no PIN is sent to it, and signing in or registering through a provider that shares it is refused. That includes the first sign-in to an [automatic account](#automatic-accounts), such as one made by an order. Accounts somebody has signed in to before keep working, and so do people with a pending [invitation](#invitations-and-requests). Set `AUTH_REFUSE_TEMPORARY_EMAILS=false` to turn it off.

The domains, subdomains included, are in `resources/temporary-email-domains.txt`, from [disposable-email-domains](https://github.com/disposable-email-domains/disposable-email-domains) (CC0). Run `bin/update-temporary-email-domains` before a release to refresh them. An application can check other forms with the rule `InternetGuru\LaravelUser\Rules\PermanentEmail`, which follows the same setting.

### Automatic Accounts

An account is considered _automatic_ when `created_by === id` and `logged_at IS NULL`. These accounts are hidden from `getDemoUsers()`. When a user registers via PIN login with the "create account" option, reusing an existing automatic account converts it to a regular account.

`User::summary()` makes a wider cut than that: it lists only accounts somebody has signed in to at least once (`scopeLoggedIn`), whoever created them, since an account opened on a customer's behalf is a placeholder for a person until that person uses it. The list's `never-logged-in` checkbox brings the rest back.

## User Keys

Accounts are keyed by a uuid: `users.id` is a 26-character lowercase Crockford Base32 string (laravel-common's `Uuid32` format), generated by laravel-common's `HasUuid32Key` trait. The model also uses laravel-common's `HasUuid32` trait, so `$user->uuid32()` and `uuid32ForHumans()` read the key. Accounts created before version 10 keep the ULID backfilled into the former `users.ulid` column; both forms are valid keys.

Add new references to users with `$table->foreignUuid32For(User::class)` or `$table->foreignUuid32('user_id')`, both `char(26)`, never `foreignId()` or `foreignIdFor()`, which makes a 36-character UUID column.

### Upgrading from numeric ids

The migration `use_uuid_as_users_primary_key` swaps `users.id` for the value in `users.ulid` and drops that column. It cannot be rolled back, so back up the database first. It repoints:

- every column with a foreign key constraint to `users.id`,
- every other integer column named `user_id`, `*_user_id` or `*_by`, such as `users.created_by` and `sessions.user_id`, unless a constraint points it at another table,
- every polymorphic relation (`*_type` and `*_id`) with a row addressing a user, only on those rows, and laravel-common's `association_histories.associable` always,
- what the application lists in config, for a reference named otherwise or a polymorphic relation that holds no user yet, such as `notifications` or `personal_access_tokens`:

```php
// config/ig-user.php
'user_references' => ['reservations' => ['owner']],
'user_morphs' => ['personal_access_tokens' => 'tokenable'],
```

An integer `*_by` column that holds something other than a user and has no constraint saying so would be converted too, so migrate a copy of the database first and check the columns it logs.

An account created without a ULID gets one first. A reference to an account that no longer exists is set to NULL, kept in a polymorphic row, and stops the migration before any change in a required column. Pending queued jobs stop it, since they name users by their old ids: let the queue finish first. Everyone stays signed in: `user_legacy_ids` keeps each old id, and on the first request a session or remember-me cookie naming one is rewritten to the uuid. Queued models and Livewire snapshots naming an old id are restored the same way, and an old id never reaches a query on `users.id`. Keep the map for at least 400 days, the remember-me cookie's lifetime; a later major drops it. On SQLite the conversion is one transaction, so a failure changes nothing, and views are dropped and recreated around it. An installation whose `users.id` is already a string is left untouched. Being irreversible, the migration stops `migrate:rollback`, `migrate:refresh` and `migrate:reset` from going past it.

Code that treats user ids as numbers, such as `(int) $user->id` in a broadcast channel or an `integer` validation rule, has to be changed.

## Blade Components

### `<x-ig-user::buttons>`

Renders socialite provider buttons for a given action.

| Prop | Default | Description |
|---|---|---|
| `providers` | `User::providers()::enabledCases()` | List of enabled providers |
| `action` | `ProviderAction::LOGIN` | Action: login, register, connect |
| `prev_url` | `User::getPreviousUrl()` | URL to redirect to after auth; one outside the application is ignored |
| `disabled` | `false` | Disable all buttons |
| `inactive` | `null` | Why the buttons cannot be used now: grays them out with this reason in a tooltip |

### `<x-ig-user::user-menu>`

Dropdown menu for authenticated users showing name, role icon, link to user detail, and logout. Shows a login link for guests.

### `<x-ig-user::system-notice>`

The messages above the page header in laravel-common's `<x-ig::notice-bar />`: the active modes, the application's system message, and the hints to link an identity, install the app or sign in. All that apply are shown, sorted by severity; the most severe is open and the others are chips. The hints show only when there is no other message, except that a required app is always asked for.

| Prop | Default | Description |
|---|---|---|
| `sysMessage` | `null` | HTML of the application's system message |
| `sysMessageType` | `'info'` | Look of the system message: `info`, `success`, `warning` or `danger`; any other value is shown as `info` |
| `sysMessageLabel` | `null` | Short name of the system message; without one its chip is named by its type |
| `notices` | `[]` | Further messages, such as one of the page, each as laravel-common's `Notice` |
| `appRequired` | `false` | The install hint says the app is mandatory |

### `<x-ig-user::pin-input>`

Alpine.js-powered 8-box PIN input with paste, backspace, and arrow key support.

| Prop | Default | Description |
|---|---|---|
| `name` | `'pin'` | Hidden input field name |
| `length` | `8` | Number of digit boxes; the server accepts only `PinLogin::PIN_LENGTH` digits |
| `prefix` | `'IG-'` | Visual prefix label |

## Add to Home Screen

The `use-app` system notice links part of its message to a guide that walks the user
through installing the site on their home screen, built on
[philfung/add-to-homescreen](https://github.com/philfung/add-to-homescreen). Any element
carrying `data-add-to-homescreen` opens the guide.

The guide is opt-in, because it needs an npm dependency the application owns. Without the
wiring below the notice degrades to plain text. To enable it:

1. Install the library:

    ```sh
    npm install pwa-add-to-homescreen
    ```

2. Alias the package's JavaScript and register the asset plugin in `vite.config.js`. The
   plugin mirrors the library's illustrations into `public/vendor/add-to-homescreen/img`,
   which the library loads at runtime and Vite therefore cannot bundle:

    ```js
    import addToHomescreenAssets from './vendor/internetguru/laravel-user/resources/js/vite-add-to-homescreen-assets.js';

    export default defineConfig({
        plugins: [laravel({ /* ... */ }), addToHomescreenAssets()],
        resolve: {
            alias: {
                'ig::user-js': path.resolve(__dirname, 'vendor/internetguru/laravel-user/resources/js'),
            },
        },
    });
    ```

    Add `/public/vendor` to `.gitignore`.

3. Import it from `resources/js/app.js`:

    ```js
    import 'ig::user-js';
    ```

    The entry loads the guide on every page, which the `use-app` hint of `<x-ig-user::system-notice />` needs: its link
    is dropped at page load when the guide is not there yet. An application that does not show the system notice and
    offers the guide from a trigger of its own may import the parts instead, and the guide only where the trigger is:

    ```js
    import mergeSearch from 'ig::user-js/merge-search';

    document.addEventListener('alpine:init', () => Alpine.data('mergeSearch', mergeSearch));

    if (document.querySelector('[data-add-to-homescreen]')) {
        import('ig::user-js/add-to-homescreen');
    }
    ```

The library also expects the site to be a valid PWA: a web manifest linked from the
layout and a square `<link rel="apple-touch-icon">` of at least 40x40 pixels, which the
guide illustrates itself with. It falls back to `/apple-touch-icon.png` when the page
declares no such link.

## User Preferences

The `user_preferences` table provides a simple key-value store per user.

```php
$user->setPreference('theme', 'dark');
$theme = $user->getPreference('theme', 'light'); // 'dark'
```

## Association History

The `User` model uses the `AssociationHistory` trait from `laravel-common`. Changes to the following fields are tracked automatically:

`name`, `email`, `phone`, `role`, `lang`, `socialite`

The history is displayed on the user detail page, visible to managers and above.

## User Policy

| Gate | Description |
|---|---|
| `crud` | User can edit themselves; admins can edit all; managers can edit users with lower/equal roles |
| `view` | Whoever passes `crud`; override it to let others open the user detail without editing it |
| `viewAny` | Managers and above can view the user list |
| `administrate` | Managers and above; needed besides `crud` to change an email |
| `setRole` | Admins can set any role; managers can set roles up to their own level, on accounts up to their own level |
| `merge` | Managers and above, both subjects editable; requires `AUTH_MERGE_ENABLED=true` |
| `viewRoleList` | Everyone signed in; override to restrict the roles and permissions page |

Publish the default policy to customise it:

```sh
php artisan vendor:publish --provider="InternetGuru\LaravelUser\LaravelUserServiceProvider" --tag="ig-user:policies"
```

## Roles and Permissions Page

`GET /roles` (route name `role-list`) documents the permission model of the whole
application: for every role, what it gains — or loses — compared to the role below it. The
user list links to it from the folded "Roles and invitations" toggle over the list.

Nothing is maintained by hand. The page discovers the policies, invokes each ability once per
role with sample arguments, and diffs the results, so a policy change shows up on the page by
itself. `ADMIN` is left out, as `User::publicRolesArray()` does everywhere else.

### Discovery

Policies come from two places: the directories listed in `ig-user.role_list.policy_paths`
(`app/Policies` by default) and the policies registered with the gate. When an application
policy extends a package one, only the application class is listed, so its overrides drive the
summary.

### Sample Arguments

An ability is invoked with arguments built by `PolicyArgumentResolver`, which knows accounts,
the roles enum and scalars. Both the acting and the target account get the evaluated role, so
an ability comparing the two reads as "what a role may do to its own peer". The accounts are
never stored, and their null key keeps every relation query empty.

An ability taking a type the resolver does not know is left out of the page rather than
reported as denied. Teach the resolver about your own models to list those abilities too:

```php
namespace App\Support;

use App\Models\Machine;
use BackedEnum;
use InternetGuru\LaravelUser\Support\PolicyArgumentResolver;
use ReflectionParameter;

class AppPolicyArgumentResolver extends PolicyArgumentResolver
{
    public function resolve(ReflectionParameter $parameter, BackedEnum $role): mixed
    {
        return match ($parameter->getType()?->getName()) {
            Machine::class => new Machine(['name' => 'Sample']),
            default => parent::resolve($parameter, $role),
        };
    }
}
```

```php
// AppServiceProvider::register()
$this->app->bind(PolicyArgumentResolver::class, AppPolicyArgumentResolver::class);
```

### Naming Abilities

Each ability is labelled by the `role-list.{Policy}@{ability}` translation line, taken from the
application first and from `ig-user::role-list` second — so an application can rename a package
ability in the words of its own domain. An unnamed ability falls back to its key, which keeps a
newly added policy visible instead of blank.

```php
// lang/en/role-list.php
return [
    'MachinePolicy@manage' => 'Manage machines',
];
```

Import the stylesheet in your `app.scss` next to the other package partials, with `ig::common/icon` for the icons of the role list and the user menu:

```scss
@import 'ig::common/icon';
@import 'ig::user/role-list';
```

## Invitations and Requests

A manager invites someone to a role in the whole application, and with `AUTH_ROLE_REQUESTS_ENABLED=true` a signed-in user
asks for one, which a manager approves with a role or declines. It needs no [instances](#instance-roles): the same
invitation link, emails, limits and pruning serve both, and the rows are stored with the reserved target `app`, `0`
(the alias `app` cannot be an instance model; the application fails to boot with one).

- **Who.** Whoever may list the users (`UserPolicy::viewAny`, `MANAGER` and above) revokes any waiting invitation, and
  invites and decides requests as far as `UserPolicy::setRole` lets them set the role by hand: on an account of the
  lowest role for an invitation, on the account itself when the link is accepted or a request approved or declined.
- **Roles.** An invitation carries a role above the lowest one, up to `invitation_max_role` and the inviter's own role,
  never `ADMIN`; the caps and the policy are applied again when the link is opened and accepted. A request is approved
  in any such role up to the approver's own.
- **Never lower.** Accepting or approving never lowers a role. Someone who already holds the role or a higher one keeps
  it, and the link stays usable. Who already has a role above the lowest one does not ask for one, and accepting an
  invitation settles a request still waiting.
- **Who is told.** The inviter learns that an invitation was accepted. A request goes to the managers, or to the
  administrators while there is none, and the approval to the person who asked.
- **Requests are off by default**, since every customer of an application with sign-in could ask.
- **Invitations can be turned off** with `AUTH_INVITATION_MAX_ROLE` set to the lowest role; the card then shows only
  what still waits, and a waiting invitation can still be revoked.
- **Limits.** The daily limits of instance invitations apply, the application counting as one instance:
  `instance_invitation_instance_limit` caps the invitations of all its managers together.

The line to invite, the invitations waiting and the requests sit in the "Roles and invitations" toggle folded over the
user list (`<x-ig-user::application-members />`), for whoever may list the users; import `ig::common/foldable` for the
toggle, `ig::user/instances` in `app.scss` for its layout and `ig::user/role-list` for the roles page it links to. A user asks with
`<x-ig-user::instance-request application />`, placed where the application wants it; it says whether they already have
a role or wait for an answer.

```php
use InternetGuru\LaravelUser\Support\ApplicationMemberships;

$memberships = app(ApplicationMemberships::class);
[$invitation, $link] = $memberships->invite('jana@example.com', Role::OPERATOR, $manager);
$memberships->request($customer);
$memberships->approve($request, Role::OPERATOR, $manager);
```

Routes: `users.invitations.store`, `users.invitations.revoke` and, with requests on, `users.requests.store`,
`users.requests.approve`, `users.requests.decline`. The link is the instances' `instances.invitation.show`, always
registered.

## Instance Roles

An application may give a user a role in one *instance* of it, such as a restaurant, a company or a team, instead of in
all of it. The role comes from the same roles enum, and one user can hold different roles in different instances.
People join an instance by an invitation link or by asking to join, which a manager of that instance confirms.

The feature is off by default. Without `AUTH_INSTANCES_ENABLED=true` the package registers no route and no policy for
it, and an application that does not use it does not change. Only the three tables are always migrated:
`user_instance_roles`, `user_instance_invitations` and `user_instance_requests`.

### Setup

1. Turn the feature on and declare which models are instances in the application's `config/ig-user.php`. The file
   holds only the keys the application sets; the package fills in the rest.

    ```php
    return [
        'instances' => env('AUTH_INSTANCES_ENABLED', true),
        'instance_models' => [
            'restaurant' => App\Models\Restaurant::class,
        ],
    ];
    ```

    The alias (`restaurant`) is what the tables store and the URLs carry. It is independent of the application's morph
    map, so it must stay the same once memberships exist. Instances are keyed by an integer.

2. Add the traits:

    ```php
    class User extends \InternetGuru\LaravelUser\Models\User
    {
        use \InternetGuru\LaravelUser\Traits\HasInstanceRoles;
    }

    class Restaurant extends Model
    {
        use \InternetGuru\LaravelUser\Traits\HasInstanceMembers;
    }
    ```

3. Import the stylesheet next to the other package partials, with `ig::common/icon` for the icons the screens render:

    ```scss
    @import 'ig::common/icon';
    @import 'ig::user/instances';
    ```

| Config key | Default | Description |
|---|---|---|
| `instances` | `false` | Turns the feature on |
| `instance_models` | `[]` | Instance models as `alias => class` |
| `instance_roles` | `operator`, `supervisor`, `manager` | Roles a user may hold in an instance |
| `instance_invitation_max_role` | `supervisor` | The highest role an invitation may carry |
| `instance_invitation_days` | `7` | Lifetime of an invitation link |
| `instance_invitation_recipient_limit` | `3` | Invitations to one address in a day, over all instances |
| `instance_invitation_instance_limit` | `20` | Invitations from one instance in a day |
| `instance_request_max_waiting` | `3` | Requests of one user waiting at a time |
| `instance_request_days` | `30` | Days a request waits before it expires |
| `instance_request_retry_days` | `7` | Wait before a declined request may be repeated |
| `instance_prune_days` | `30` | Days settled invitations and requests are kept |

### Checking a Role

A member of an instance keeps the lowest role in the application as a whole, and the two are never mixed:
`isManagerPlus()` asks about the application and `isManagerPlusIn($restaurant)` about one instance. The magic
`is{Role}()` methods do not cover the instance checks, so `HasInstanceRoles` spells them out:

```php
$user->instanceRole($restaurant);                  // Role or null
$user->isMemberOf($restaurant);
$user->isOperatorPlusIn($restaurant);
$user->isSupervisorPlusIn($restaurant);
$user->isManagerPlusIn($restaurant);
$user->isManagerIn($restaurant);
$user->hasInstanceRole($restaurant, Role::SUPERVISOR);           // exactly
$user->hasInstanceRoleAtLeast($restaurant, Role::SUPERVISOR);
$user->instanceMemberships();                      // HasMany of UserInstanceRole
$user->instanceIds(Restaurant::class);             // subquery of instance keys, for whereIn()
```

An instance model with `HasInstanceMembers` has `instanceMemberships()`, `instanceInvitations()` and
`instanceRequests()`, and three methods to override: `instanceName()` (its `name` by default), `instanceUrl()` (where a
person lands after joining, `/` by default) and `instanceMembersUrl()` (the members screen the emails link to).

A role is looked up once per request and remembered in `InstanceContext`, which is bound as scoped, so nothing reaches
the next request under Octane. The same object holds the instance a request works in, for an application that sets it
in a middleware: `app(InstanceContext::class)->setCurrent($restaurant)` and `->current()`. Never keep either in a
static property or a singleton. A membership changed through its model is seen at once; one written past the model, by
a query, is seen by the next request.

### Changing Members

Every change goes through `InternetGuru\LaravelUser\Support\InstanceMemberships`, which the package's screens use too:

```php
$memberships = app(InstanceMemberships::class);

$memberships->add($restaurant, $user, Role::MANAGER);              // by the application itself: the first manager
$memberships->changeRole($membership, Role::SUPERVISOR, $manager);
$memberships->remove($membership, $manager);
$memberships->request($restaurant, $user);                         // ask to join
$memberships->approve($request, Role::OPERATOR, $manager);
$memberships->decline($request, $manager);
[$invitation, $link] = $memberships->invite($restaurant, 'jana@example.com', Role::OPERATOR, $manager);
$memberships->revoke($invitation, $manager);
$memberships->accept($token, $user);
```

Each change runs in a transaction that locks the instance's row and reads the members again with a lock, so the rules
hold when two people act at once. A refused change throws `InstanceMembershipException`, whose message is written for
the user, or an `AuthorizationException`.

- **Who acts.** The last argument is the acting user. Their role is read again inside the transaction and
  `UserInstancePolicy` asked again, so a manager demoted a moment ago changes nothing. Without it the application
  itself acts and only the last rule below applies.
- **Reach.** Nobody gives or touches a role above their own in the instance. An administrator of the application
  (`ADMIN`) is the exception and looks after every instance.
- **MANAGER.** A member becomes `MANAGER` only from a `MANAGER` of that instance: by a promotion, or by an invitation
  when `instance_invitation_max_role` allows it. A request is confirmed in a role below it. The first manager is added
  by the application with `add()`.
- **The last MANAGER** is never removed or demoted, whoever asks. Deleting their account throws the same
  `InstanceMembershipException` until someone else holds the role. Deleting memberships directly by a query goes past
  this rule.
- **Joining again** never moves a member down.

`InstanceMemberAdded` and `InstanceMemberRemoved` are fired once the change is committed, each with the
`UserInstanceRole` as `$event->membership`; `resolveInstance()` on it gives the instance. The removal event is the
place for an application's cleanup. It also fires for every membership of a deleted account or instance, but not for
rows deleted by a query.

### Requests to Join

A signed-in user asks to join through `<x-ig-user::instance-request>`, and a `MANAGER` of the instance confirms the
request on the members screen and picks the role. The managers are emailed about a new request and the user about
its approval; neither email shows the other side's IP address or time zone. A request to an instance that has no
manager goes to the administrators of the application instead, and the user is told so.

- One request per user and instance waits at a time, and at most `instance_request_max_waiting` per user over all
  instances. The route is throttled to 5 requests an hour.
- A request nobody settles expires after `instance_request_days`, and a declined one may be repeated after
  `instance_request_retry_days`.
- Becoming a member in any other way settles the request.

```blade
{{-- The application already knows the instance --}}
<x-ig-user::instance-request :instance="$restaurant" />

{{-- The application finds the instance out itself, e.g. from the address of a venue --}}
<x-ig-user::instance-request :action="route('restaurants.join')">
    <x-ig::input type="url" name="venue_url" required>@lang('restaurants.join.venue')</x-ig::input>
</x-ig-user::instance-request>
```

In the second form the application's controller resolves the instance and calls `InstanceMemberships::request()`.

### Invitations

An invitation is a one-time link bound to an instance and a role, emailed to any address. Whoever opens it signs in
or registers by any method and becomes a member; the managers are emailed when that happens.

- The link holds 48 random characters as `?token=`, which laravel-common masks in logs. The database stores only
  their SHA-256, so the link is shown once, right after it is made. On its way there it is flashed to the manager's
  session encrypted, for that one page, and the queued email is encrypted too.
- Opening the link only previews the invitation. The first request moves the secret into the visitor's session,
  encrypted, and redirects to the same address without it; a value of another length is dropped. The page a browser
  renders therefore has no secret in its address, for analytics or as a referrer, the session never records the
  address with the secret as the previous page, and the page is sent with `Referrer-Policy: no-referrer`.
- Accepting is a `POST` by a signed-in user with a CSRF token, which uses the link up by one conditional update.
- The role is capped at `instance_invitation_max_role` and at the inviter's own role.
  Both are applied again when the link is opened: a link of an inviter who may no longer invite opens nothing.
- A member who already holds the role or a higher one keeps it, and the link stays usable.
- Inviting the same address again revokes its earlier link. A link expires after `instance_invitation_days` and can
  be revoked on the members screen.
- One address gets at most `instance_invitation_recipient_limit` invitations a day, from all instances together, and
  one instance sends at most `instance_invitation_instance_limit` a day.
- The email names the inviter and shows neither their IP address nor their time zone. laravel-common 9.6 or newer is
  required, which no longer stores the bodies of sent mail.
- In demo mode (`app.demo`), where anyone signs in as anyone, an invitation can be accepted only by the account of the
  address it was sent to, and it is emailed only when that address has an account.

Settled invitations (accepted, revoked or expired) and requests (declined or expired) are deleted
`instance_prune_days` after they were settled, by a `model:prune` the package schedules daily while the feature is on.

### Screens and Routes

| Route name | URI | Description |
|---|---|---|
| `instances.members.index` | GET `/instances/{instanceType}/{instanceKey}/members` | The members screen |
| `instances.members.update` | POST `/instances/{instanceType}/{instanceKey}/members/{membership}` | Change a role (`member_role`) |
| `instances.members.remove` | POST `…/members/{membership}/remove` | Remove a member, or leave |
| `instances.invitations.store` | POST `…/invitations` | Invite (`email`, `role`) — throttled: 20 per hour |
| `instances.invitations.revoke` | POST `…/invitations/{invitation}/revoke` | Revoke an invitation |
| `instances.requests.store` | POST `…/requests` | Ask to join — throttled: 5 per hour |
| `instances.requests.approve` | POST `…/requests/{joinRequest}/approve` | Confirm a request (`request_role`) |
| `instances.requests.decline` | POST `…/requests/{joinRequest}/decline` | Decline a request |
| `instances.invitation.show` | GET `/instance-invitation` | Preview an invitation |
| `instances.invitation.accept` | POST `/instance-invitation` | Accept the previewed invitation |

`{instanceType}` is the alias and `{instanceKey}` the model's route key. Build an address with
`Instances::route('members.index', $restaurant)` (`InternetGuru\LaravelUser\Support\Instances`).

The screens are components, each deciding by itself whether it has anything to show:

| Component | Shows |
|---|---|
| `<x-ig-user::instance-members :instance="$restaurant" />` | One card with the members and their roles, who asks to join, a line to invite and the waiting invitations; nothing to someone who may not `manageMembers` |
| `<x-ig-user::instance-request :instance="$restaurant" />` | The form to ask to join, or where the request stands |
| `<x-ig-user::instance-roles />` | The instances the signed-in user is a member of, each with a way to leave; the user detail page shows it on one's own detail |

An application may place the members screen on a page of its own and return that page from the instance's
`instanceMembersUrl()`. The invitation page is the `ig-user::instances.invitation` view. The views are overridden in
`resources/views/vendor/ig-user` like the others, and their texts are in `ig-user::instances`.

A manager who gives up their own role is sent to the instance's `instanceUrl()`, and a member who leaves to their own
detail. Removing a membership answers 403 to someone who may not manage members, whether the membership exists or
not, unless it is their own, and an instance that does not exist answers 403 like a foreign one to everyone but an
administrator.

Where people hold their roles in instances, the role in the whole application says nothing to them: with the feature
on, the user detail and the user menu show it only to an administrator.

### Policy

`UserInstancePolicy` is registered for `UserInstanceRole` and called with the instance:

```php
Gate::authorize('manageMembers', [UserInstanceRole::class, $restaurant]);
```

| Gate | Description |
|---|---|
| `manageMembers` | See the members, change roles, remove members and decide requests: `MANAGER` and above in the instance, and administrators of the application |
| `invite` | Send and revoke invitations: as `manageMembers` |
| `requestToJoin` | Ask to join: every signed-in user |

To change it, extend the class and register yours in the application's service provider:
`Gate::policy(UserInstanceRole::class, AppUserInstancePolicy::class)`.

### Naming the Roles

A role held in an instance has a name of its own, `ig-user::user.instance-roles.{role}`, so an application words it
for its domain without renaming the roles of the whole application:

```php
// lang/vendor/ig-user/cs/user.php
return [
    'instance-roles.operator' => 'Obsluha',
    'instance-roles.supervisor' => 'Vedoucí',
    'instance-roles.manager' => 'Majitel',
];
```

`Instances::roleLabel($role)` gives the name and `formatInstanceRoleLabel($role)` the label. An application's own
roles enum provides the names by implementing `InternetGuru\LaravelUser\Contracts\HasInstanceTranslation`; without it
its `translation()` is used.

### Role List

With the feature on, `/roles` gains a second section: what each instance role may do in an instance, compared to
the role below it, the lowest one compared to a signed-in user who is not a member. Its heading and introduction are
`ig-user::role-list.instance-roles.title` and `.description`. Only an administrator still sees the roles of the whole
application above it; everyone else sees the instance roles alone.

The abilities are evaluated with an unsaved account of the lowest role in the application that holds the instance
role in memory only, and a parameter typed as an instance model gets an unsaved sample. Nothing is read from the
database. An ability over another model of the application shows once the application's resolver builds that model
hung on an instance; `isInInstance()` tells the two evaluations apart where the samples should differ:

```php
public function resolve(ReflectionParameter $parameter, ?BackedEnum $role): mixed
{
    return match ($parameter->getType()?->getName()) {
        Offer::class => (new Offer)->setRelation('restaurant', new Restaurant),
        default => parent::resolve($parameter, $role),
    };
}
```

## IgUserSeeder

The package ships with `IgUserSeeder` for seeding the Internet Guru team accounts with Google/Seznam socialites and `ADMIN` role. Use it in your `DatabaseSeeder`:

```php
$this->call(\InternetGuru\LaravelUser\Database\Seeders\IgUserSeeder::class);
```

## Publishing

| Tag | Destination | Description |
|---|---|---|
| `ig-user:translations` | `lang/vendor/ig-user/` | Language files — cs, en, da |
| `ig-user:views` | `resources/views/vendor/ig-user/` | Blade views |
| `ig-user:policies` | `app/Policies/` | UserPolicy |

```sh
php artisan vendor:publish --provider="InternetGuru\LaravelUser\LaravelUserServiceProvider" --tag="ig-user:translations"
php artisan vendor:publish --provider="InternetGuru\LaravelUser\LaravelUserServiceProvider" --tag="ig-user:views"
```

## Shared Tests

The package ships [Pest](https://pestphp.com/) tests that every application built on it should pass. Register the HTTP tests from a feature test file and the browser tests (they need `pestphp/pest-plugin-browser`) from a file in `tests/Browser`:

```php
// tests/Feature/UserTest.php
use InternetGuru\LaravelUser\Testing\UserTests;

UserTests::register(demo: false);
```

```php
// tests/Browser/UserTest.php
use InternetGuru\LaravelUser\Testing\UserTests;

UserTests::registerBrowser(demo: false);
```

In demo mode (`app.demo`), register both with `demo: true` from a file that turns it on, e.g. `beforeEach(fn () => config(['app.demo' => true]));`.

| Tests | What is tested |
| --- | --- |
| `register()` | The login form (the PIN form, or the demo user list with `demo: true`); guests and `/register` redirected to the login; a signed-in user sent away from it; an unknown address refused unless it registers; the PIN email; the user list for a manager but not a customer; the user detail. |
| `registerBrowser()` | Signing in and registering by typing the emailed PIN, which submits itself, and a wrong PIN (or signing in from the demo list with `demo: true`); renaming a user on the detail page. |
| `register()`, invitations | A manager inviting someone to a role in the application, and the invited person getting it through the link; skipped where no manager may invite. |
| `registerInstances()` | With [instance roles](#instance-roles) on, and given a closure that creates an instance (`UserTests::registerInstances(fn () => Restaurant::factory()->create())`): a role in an instance kept apart from the role in the application; the members screen for a manager of the instance only; the last manager staying; asking to join and a manager confirming; an invited person joining once, through a link that hides its secret. |

The tests use the application's `UserFactory` with `withRole()` and fake notifications.

## Considerations

Changes worth considering that were not carried out yet: what to do and why.

- **Update the packages with security advisories in the lock.** `composer audit` reports phpseclib/phpseclib, symfony/yaml and laravel/pint in `composer.lock`. The lock serves only this package's own tests and CI, as applications resolve their own versions. Update the three packages, run the tests and drop this item.
- **Safe mode: ask for a fresh PIN before a manager's sensitive actions.** The PIN pages are open only to guests, so this needs a confirmation step of its own, like Laravel's `password.confirm`.
- **Safe mode: mask emails and phones below a manager.** User pages are manager-only already; the instance member lists are not. Build the masking helper in laravel-common, and mind that sorting or filtering a masked column reveals it.
- **OAuth: show every configured provider.** `Provider::enabledCases()` hides providers by `{X}_OAUTH_ENABLED`. Instead, show every provider whose `client_id` and `client_secret` are set (detected, no flag), so a missing client never renders a failing button. Show the highlighted ones as full buttons and the rest behind a "More providers" button, hidden when empty. Keep a stable order: highlighted ones in the order of their default set, the rest in enum order, so buttons do not jump between visits.
- **OAuth: highlight by language, with an override.** Pick the highlighted providers from hard-coded default sets in the package, keyed by app locale or `Accept-Language` rather than IP (e.g. `cs`/`sk` → Seznam, Google; otherwise Google, Facebook), since language predicts which accounts a user has better than location does. Resolve it per request, not in config, so `config:cache` does not freeze it. Replace `{X}_OAUTH_ENABLED` with `{X}_OAUTH_HIGHLIGHT`: unset follows the default set, `true`/`false` overrides it.
- **OAuth: last-used provider first.** Remember the provider the user last signed in with in a cookie and always show it first as a full button, ahead of the default set.
- **Shared accounts with a personal PIN.** Let a shared login, such as one for a shop counter, work with its regular permissions while selected sensitive operations ask for a personal PIN that identifies the real user. The operation then runs and is logged under that user, and only if that user has the permission. It belongs here because it is about identity and permissions, and every app with a shared terminal would reuse it. Settle PIN hashing, lockout after failed attempts and the audit trail first.
- **Role requests: settle one when the role is set by hand.** Delete a waiting request for a role in the application (`user_instance_requests` with the target `app`) once a manager gives the person a role on the user detail. The card hides it, but until it expires it counts toward `instance_request_max_waiting` and shows again if the role is taken away. Decide first where it belongs: in `UserController::update`, or on the `User` model to cover applications that change the role in their own code.
- **Open "Roles and invitations" when a decision is waiting.** The folded toggle over the user list already opens itself on a fresh invitation link or a validation error, but not when a role request or an invitation is merely waiting, so a manager does not see those until they expand it. Have the view open the `<details>` when `<x-ig-user::application-members />` has a pending request or invitation too — the component knows (`shown()['requests']`/`['invitations']`); expose a `startsOpen()` on it or pass the flag in from `UserController::index` — and keep it collapsed otherwise. Remove this note once it does.
- **The user-list toggle is gated on `viewRoleList`.** Both the roles link and the invitation management now sit inside one `@can('viewRoleList')` toggle, so an application that narrows `viewRoleList` below the role that may invite would hide invitation management on the user list (it was previously gated only by the component's own `viewAny`). No IG app does this today (managers always pass the default, and giftcarder sets operator+). If one needs to, split the gate: render the `<details>` for `viewAny`, keep only the link in `@can('viewRoleList')`, and skip the toggle when neither part renders.
- **Apps overriding `ig-common::layouts.base` must skip an empty subtitle.** The user-list page now leaves its subtitle empty, and laravel-common `14.14.1`'s base layout omits an empty `<p class="lead">`. An application that overrides `layouts.base` in `resources/views/vendor/ig-common` renders its own heading block, so it needs the same `@if (filled($description))` guard, or the blanked subtitle leaves a gap under "Users and roles" (giftcarder done). Remove this note once the IG apps that override the layout carry the guard.
- **Run the package tests under the strict translator.** The test harness does not register laravel-common's strict `TranslationServiceProvider`, so an empty or missing translation that 500s a real application (as `11.6.1`'s empty `users.index.description` did) passes here and is caught only by a consuming app's shared tests. Register the strict translator in the test bootstrap so the package catches these itself. Remove once done.
- **Add-to-homescreen guide on `<x-ig::modal>`.** Replace the `pwa-add-to-homescreen` library with a component on `<x-ig::modal>`: one block of steps per platform, a native Install button where the browser offers one, and text in `lang/`. The library needs a layer of patches and looks unlike the other modals, while the modal now handles focus itself (laravel-common). Needs a major version and Pavel's review first. Once done, remove the npm package, the `addToHomescreenAssets` Vite plugin, `resources/js/add-to-homescreen.js`, `add-to-homescreen.scss` and their README setup.
- **PIN sign-in: check the shared limit on wrong PINs against real traffic.** The default of `AUTH_PIN_FAILED_LIMIT` (30 an hour) is an estimate. After about two weeks in the applications, count the `Invalid PIN login attempt` lines per hour and adjust the default. Nothing in the applications to remove.
- **PIN sign-in: check the shared limits on PIN emails against real traffic.** The defaults of `AUTH_PIN_SENT_LIMIT` and `AUTH_PIN_SENT_NEW_LIMIT` (three times `AUTH_PIN_EMAIL_LIMIT`, at least 30 an hour each) come from a few days of logs of small shops, which sent 1 to 3 in their busiest hours. After about two weeks in the applications, count the `Mail sent` lines of `PinLoginNotification` per hour and adjust them. Nothing in the applications to remove.
- **Side tabs: share them through laravel-common.** The tabs of the user detail (`users/show.blade.php`, `.user-tabs` in `_user-detail.scss`) copy giftcarder's settings tabs (`optionTabs`, `.option-tabs`). Make one component of them in laravel-common, then use it in both and remove the two copies.
- **Devices: sign out a single one, and let admins sign out others.** A single device needs a remember token of its own instead of the one shared by the account. An admin button can already replace the other account's token with `DeviceSignIns`; it would have cut off an attacker's accounts in December 2026 (IG-544). Remove "sign out another user" from giftcarder's considerations once done.
- **PIN sign-in: configurable and tighter limits.** The 5 tries and 5 emails an hour per address are constants in `Models\PinLogin`. Add config keys next to `pin_email_limit`, so an application with shared or test accounts can raise them, and consider a daily cap: each new PIN brings 5 fresh tries, so an address can still be guessed at 25 times an hour. With 8 digits that is about a 0.2% chance in a year, while a cap lets anyone lock an address out for the day, so it may not be worth it. In the same change, store the new PIN and clear its tries under one lock, as a try landing between the two is not counted. Update the table under PIN Login once done.
- **PIN sign-in: a second factor for staff.** Offer passkeys, or require Google sign-in with 2-step verification, for the higher roles. A longer PIN does not help against a stolen mailbox or phishing. Nothing in the applications to remove.
- **Refuse changing to a temporary email.** A signed-in user can still switch to one on the user detail, as only opening an account is checked. Add the rule `PermanentEmail` to `UserController::updateEmail()` and mention it under Temporary Emails.

## License & Commercial Terms

### License

Copyright © 2026 **Internet Guru**

This software is licensed under the [Creative Commons Attribution-NonCommercial-ShareAlike 4.0 International (CC BY-NC-SA 4.0)](http://creativecommons.org/licenses/by-nc-sa/4.0/) license.

> **Disclaimer:** This software is provided "as is", without warranty of any kind, express or implied. In no event shall the authors or copyright holders be liable for any claim, damages or other liability.

### Commercial Use

The standard CC BY-NC-SA license prohibits commercial use. If you wish to use this software in a commercial environment or product, we offer **flexible commercial licenses** tailored to:

* Your company size.
* The nature of your project.
* Your specific integration needs.

**Note:** In many instances, especially for startups or small-scale tools, this may result in no fees being charged at all. Please contact us to obtain written permission or a commercial agreement.

**Contact for Licensing:** [info@internetguru.io](mailto:info@internetguru.io)

### Professional Services

Are you looking to get the most out of this project? We are available for:

* **Custom Development:** Tailoring the software to your specific requirements.
* **Integration & Support:** Helping your team implement and maintain the solution.
* **Training & Workshops:** Seminars and hands-on workshops for your developers.

Reach out to us at [info@internetguru.io](mailto:info@internetguru.io) — we are more than happy to assist you!
