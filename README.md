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
- **What ends it.** Signing out on any device: Laravel then replaces the account's `remember_token`, so every other device's cookie stops matching once its current session ends. In a demo application (`app.demo`) signing out ends only that browser's sign-in, since everyone shares the demo accounts; it then fires Laravel's `CurrentDeviceLogout` event instead of `Logout`. Also deleting the cookie, for example by clearing site data.
- **Notice.** A browser whose cookie no longer matches, for example after signing out on another device, is told on the first page that shows messages that it was signed out on this device for security reasons, with a link to sign in again. The notice is a `warning` toast of laravel-common's `<livewire:ig-messages />` (10.7 or later); the middleware removes the cookie only once a page contains the notice, so it appears once and survives redirects and pages without messages. An expired cookie is no longer sent by the browser, so it gets no notice. Neither does a cookie this application cannot read or one naming a user it does not have, such as another application's on the same host or a deleted user's; it is left alone.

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
| `AUTH_MERGE_ENABLED` | `false` | Set to `true` to allow merging user accounts |
| `AUTH_MERGE_INLINE_LIMIT` | `100` | Up to this many merge candidates are embedded in the user detail and filtered in the browser; above it the picker searches the server |
| `AUTH_SYSTEM_NOTICE_ROLE` | `operator` | Lowest role that sees the system notice install hint; unknown value hides it for everyone |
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

The `socialite.action` route accepts a `provider` and an `action`: `login`, `loginAndConnect`, `register`, `connect`, or `disconnect`. Use `socialite.callback` for the OAuth return URL.

### Routes

| Route name | URI | Description |
|---|---|---|
| `login` | GET `/login` | Unified login page |
| `logout` | GET `/logout` | Log out |
| `pin-login.form` | POST `/pin-login/send` | Send PIN email |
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

## PIN Login

PIN login allows users to authenticate with a 6-digit PIN sent to their email address. The PIN is prefixed with `IG-` in the UI, for example `IG-123456`.

### Flow

1. User submits their email on the unified `/login` page.
2. The server sends a PIN email and redirects to `/pin-login/verify`. The address stays in the session, never in a URL, and the email carries no link; without it in the session, the verify page redirects to `/login`.
3. User enters the PIN in the 6-box input; a hidden field assembles the full value.
4. On success, the user is logged in and redirected.

### Settings

| Setting | Value |
|---|---|
| PIN lifetime | 10 minutes |
| Resend throttle | 1 minute |
| Verify throttle | 5 attempts per 10 minutes |
| PIN format | `IG-` prefix + 6-digit numeric code |

### Send Form Options

- **Create account if not found** – when checked, a new account is created for unknown emails.

### reCAPTCHA

The PIN send form is protected by reCAPTCHA v3. Ensure `laravel-common` reCAPTCHA is configured.

## Language and Locale

The `SetAppLocale` middleware, registered automatically in the `web` group, handles language detection and persistence.

### Priority Order

1. Explicit `?lang=` query parameter.
2. Authenticated user's `lang` column.
3. Session-stored locale.
4. Browser `Accept-Language` header — Slovak falls back to Czech if Czech is configured.
5. `app.locale` config default.

### Lang Domains

Map languages to dedicated domains via `LANG_DOMAINS`:

```env
LANG_DOMAINS=cs:example.cz,da:example.dk
```

- Requests on a lang domain always enforce that domain's language.
- When a user switches to a language that has a dedicated domain, they are redirected there.
- When a user switches to a language without a dedicated domain while on a lang domain, they are redirected to `app.www`.

Language is saved to the authenticated user's `lang` column on every explicit change.

## User Management

The package provides a user list at `/users` and a user detail page at `/users/{user}`, built on `laravel-model-browser`. Access is controlled by `UserPolicy`.

Users can update their own `name`, `email`, `phone`, and `role` via POST to `/users/{user}`. Role changes are subject to the `setRole` policy.

### Phone Numbers

`users.phone` is stored in E.164 by laravel-common's `E164PhoneCast` and validated with its `Phone` rule, so a number typed without a country code gets the default region's (`IG_PHONE_DEFAULT_REGION`, else the region of `app.locale`). The user detail page shows it as a dial link and prefills the edit field in the international format.

### User Names

The `InternetGuru\LaravelUser\Rules\PersonName` rule validates a name: it starts with a letter or digit, holds at least two letters or digits, and uses only letters, digits, spaces and `. ' -`. The user detail form applies it.

When a provider shares no usable name, and on PIN registration, the name is made of the e-mail by `User::nameFromEmail()`: the local part without a `+tag`, separators turned into spaces, trailing digits dropped, title case, and a period kept after a one- or two-letter word. A result with fewer than two letters or digits gets the domain without its top-level domain appended.

| E-mail | Name |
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

A candidate list of at most `User::MERGE_CANDIDATES_SHOWN` accounts is listed straight away, each row with an **Add** button and no search box at all. A longer one is searched by typing: the search matches name and e-mail, accents ignored on both sides (it uses `whereLikeUnaccented` from laravel-model-browser), nothing is listed until something is typed, and a query still matching more accounts than the list holds asks for a narrower one instead of paginating. The candidate list never loads the whole table: while an installation holds at most `AUTH_MERGE_INLINE_LIMIT` candidates they travel with the page and are filtered in the browser, and above that every keystroke searches `users.merge-candidates` instead. An account already in the group keeps its row, greyed out and with its button disabled, so adding one does not pull the rows below it up. The `merge` ability authorizes the picked account again on the way in.

### Automatic Accounts

An account is considered _automatic_ when `created_by === id` and `logged_at IS NULL`. These accounts are hidden from `getDemoUsers()`. When a user registers via PIN login with the "create account" option, reusing an existing automatic account converts it to a regular account.

`User::summary()` makes a wider cut than that: it lists only accounts somebody has signed in to at least once (`scopeLoggedIn`), whoever created them, since an account opened on a customer's behalf is a placeholder for a person until that person uses it. The list's `never-logged-in` checkbox brings the rest back.

## User Keys

Accounts are keyed by a uuid: `users.id` is a 26-character lowercase Crockford Base32 string (laravel-common's `Uuid32` format), generated with `generateBase32Uuid()`. `$user->uuid` reads the same value, for laravel-common's `Uuid32` helpers. Accounts created before version 10 keep the ULID backfilled into the former `users.ulid` column; both forms are valid keys.

Add new references to users with `$table->foreignIdFor(User::class)` or `$table->foreignUlid('user_id')`, both `char(26)`, never `foreignId()`.

### Upgrading from numeric ids

The migration `use_uuid_as_users_primary_key` swaps `users.id` for the value in `users.ulid` and drops that column. It cannot be rolled back, so back up the database first. It repoints:

- every column with a foreign key constraint to `users.id`, found in the schema,
- `users.created_by`, `sessions.user_id` and laravel-common's `association_histories` (`author_id`, and `associable_id` on rows of a user),
- the application's columns listed in config, which it cannot find on its own:

```php
// config/ig-user.php
'user_references' => ['reservations' => ['created_by']], // unconstrained columns
'user_morphs' => ['personal_access_tokens' => 'tokenable'], // polymorphic relations
```

List `notifications` => `notifiable` too when the application stores notifications in the database.

An account created without a ULID gets one first. A reference to an account that no longer exists is set to NULL, kept in a polymorphic row, and stops the migration before any change in a required column. Every user is signed out: the `sessions` table is emptied, and sessions kept elsewhere or remember-me cookies no longer match an account. On SQLite the conversion is one transaction, so a failure changes nothing, and views are dropped and recreated around it. An installation whose `users.id` is already a string is left untouched. Being irreversible, the migration stops `migrate:rollback`, `migrate:refresh` and `migrate:reset` from going past it.

Code that treats user ids as numbers, such as `(int) $user->id` in a broadcast channel or an `integer` validation rule, has to be changed.

## Blade Components

### `<x-ig-user::buttons>`

Renders socialite provider buttons for a given action.

| Prop | Default | Description |
|---|---|---|
| `providers` | `User::providers()::enabledCases()` | List of enabled providers |
| `action` | `ProviderAction::LOGIN` | Action: login, register, connect |
| `prev_url` | `User::getPreviousUrl()` | URL to redirect to after auth |
| `disabled` | `false` | Disable all buttons |

### `<x-ig-user::user-menu>`

Dropdown menu for authenticated users showing name, role icon, link to user detail, and logout. Shows a login link for guests.

### `<x-ig-user::pin-input>`

Alpine.js-powered 6-box PIN input with paste, backspace, and arrow key support.

| Prop | Default | Description |
|---|---|---|
| `name` | `'pin'` | Hidden input field name |
| `length` | `6` | Number of digit boxes |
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
| `viewAny` | Managers and above can view the user list |
| `administrate` | Managers and above |
| `setRole` | Admins can set any role; managers can set roles up to their own level |
| `merge` | Managers and above, both subjects editable; requires `AUTH_MERGE_ENABLED=true` |
| `viewRoleList` | Everyone signed in; override to restrict the roles and permissions page |

Publish the default policy to customise it:

```sh
php artisan vendor:publish --provider="InternetGuru\LaravelUser\LaravelUserServiceProvider" --tag="ig-user:policies"
```

## Roles and Permissions Page

`GET /role-list` (route name `role-list`) documents the permission model of the whole
application: for every role, what it gains — or loses — compared to the role below it.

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

Import the stylesheet in your `app.scss` next to the other package partials:

```scss
@import 'ig::user/role-list';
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
| `register()` | The login form (the PIN form, or the demo user list with `demo: true`); guests and `/register` redirected to the login; a signed-in user sent away from it; an unknown address refused unless it registers; the PIN e-mail; the user list for a manager but not a customer; the user detail. |
| `registerBrowser()` | Signing in and registering by typing the e-mailed PIN, which submits itself, and a wrong PIN (or signing in from the demo list with `demo: true`); renaming a user on the detail page. |

The tests use the application's `UserFactory` with `withRole()` and fake notifications.

## Considerations

Changes worth considering that were not carried out yet: what to do and why.

- **OAuth: show every configured provider.** `Provider::enabledCases()` hides providers by `{X}_OAUTH_ENABLED`. Instead, show every provider whose `client_id` and `client_secret` are set (detected, no flag), so a missing client never renders a failing button. Show the highlighted ones as full buttons and the rest behind a "More providers" button, hidden when empty. Keep a stable order: highlighted ones in the order of their default set, the rest in enum order, so buttons do not jump between visits.
- **OAuth: highlight by language, with an override.** Pick the highlighted providers from hard-coded default sets in the package, keyed by app locale or `Accept-Language` rather than IP (e.g. `cs`/`sk` → Seznam, Google; otherwise Google, Facebook), since language predicts which accounts a user has better than location does. Resolve it per request, not in config, so `config:cache` does not freeze it. Replace `{X}_OAUTH_ENABLED` with `{X}_OAUTH_HIGHLIGHT`: unset follows the default set, `true`/`false` overrides it.
- **OAuth: last-used provider first.** Remember the provider the user last signed in with in a cookie and always show it first as a full button, ahead of the default set.
- **Shared accounts with a personal PIN.** Let a shared login, such as one for a shop counter, work with its regular permissions while selected sensitive operations ask for a personal PIN that identifies the real user. The operation then runs and is logged under that user, and only if that user has the permission. It belongs here because it is about identity and permissions, and every app with a shared terminal would reuse it. Settle PIN hashing, lockout after failed attempts and the audit trail first.
- **Add-to-homescreen guide on `<x-ig::modal>`.** Replace the `pwa-add-to-homescreen` library with a component on `<x-ig::modal>`: one block of steps per platform, a native Install button where the browser offers one, and text in `lang/`. The library needs a layer of patches and looks unlike the other modals, while the modal now handles focus itself (laravel-common). Needs a major version and Pavel's review first. Once done, remove the npm package, the `addToHomescreenAssets` Vite plugin, `resources/js/add-to-homescreen.js`, `add-to-homescreen.scss` and their README setup.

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
