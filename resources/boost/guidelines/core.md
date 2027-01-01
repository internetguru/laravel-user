# Laravel User (internetguru/laravel-user)

Accounts, sign-in (Google, Seznam, emailed PIN, demo), roles, locale and the user management screens. The full reference is `vendor/internetguru/laravel-user/README.md`.

## Accounts and roles

- The application's `App\Models\User` extends `InternetGuru\LaravelUser\Models\User`. Put app-specific relations and methods there, never in the package.
- User ids are strings: a 26-character Base32 uuid (`$user->id`, also `$user->uuid32()`). Reference users with `$table->foreignUuid32For(User::class)` or `foreignUuid32('user_id')`, never `foreignIdFor()` (a 36-character column) or `foreignId()`, and never cast or validate a user id as an integer. List an unconstrained or polymorphic user column in `ig-user.user_references` / `ig-user.user_morphs`.
- Roles are the five-level `InternetGuru\LaravelUser\Enums\Role`: `CUSTOMER` 10, `OPERATOR` 20, `SUPERVISOR` 30, `MANAGER` 40, `ADMIN` 50. An application may swap the enum through `User::roles()`, so reach cases with `User::roles()::MANAGER` rather than hard-coding the package enum.
- Check roles with the magic methods `$user->isManager()` (exactly) and `$user->isManagerPlus()` (that level or higher). Compare levels, never role names. `User::publicRolesArray()` leaves out `ADMIN`, and `User::roleOptions()` feeds a select.
- `Role` implements laravel-common's `HasLabel`: show a role with `$role->toLabelHtml()`. In a user list use `formatUserRoleLabel`; `formatUserRole` stays plain text for sorting and export. Don't add an application-side role formatter.
- Authorization goes through policies. `UserPolicy` provides `crud`, `view` (open the user detail read-only; same as `crud` unless overridden), `viewAny`, `administrate`, `setRole`, `merge` and `viewRoleList`; publish it (`--tag=ig-user:policies`) only to change it.
- Validate a person's name with `new InternetGuru\LaravelUser\Rules\PersonName` (starts with a letter or digit, at least 2 letters or digits, only letters, digits, spaces and `. ' -`). When a user is created without a name, use `User::nameFromEmail($email)` rather than leaving it empty.
- `/roles` (route name `role-list`) documents every policy ability per role automatically. Name a new ability with the flat translation key `'{Policy}@{ability}'` in `lang/<locale>/role-list.php`, e.g. `'MachinePolicy@manage' => 'Manage machines'`.

## Invitations and requests for a role

- A manager invites someone by email to a role in the whole application from the card above the user list (`<x-ig-user::application-members />`, styles from `ig::user/instances`); the role is capped by `AUTH_INVITATION_MAX_ROLE` and the inviter's own role and never lowers one already held. With `AUTH_ROLE_REQUESTS_ENABLED=true` a signed-in user asks for a role with `<x-ig-user::instance-request application />`. Change these only through `InternetGuru\LaravelUser\Support\ApplicationMemberships` (`invite`, `revoke`, `accept`, `request`, `approve`, `decline`).

## Roles in an instance

Opt-in (`AUTH_INSTANCES_ENABLED=true`, off by default): a user holds a role in one instance of the application, such as a restaurant or a team, and joins it by an invitation link or a request a manager confirms. Read the "Instance Roles" section of the README before using it.

- Declare instance models in `config/ig-user.php` as `'instance_models' => ['restaurant' => Restaurant::class]`; the alias is stored and must not change. The application's `User` uses `InternetGuru\LaravelUser\Traits\HasInstanceRoles`, the instance model `HasInstanceMembers`.
- A member of an instance keeps the lowest role in the application. Never mix the two checks: `$user->isManagerPlus()` asks about the whole application, `$user->isManagerPlusIn($restaurant)` about one instance. The magic `is{Role}()` methods have no `…In` form; use `instanceRole()`, `isMemberOf()`, `isOperatorPlusIn()`, `isSupervisorPlusIn()`, `isManagerPlusIn()`, `isManagerIn()` and `hasInstanceRoleAtLeast()`.
- Change members only through `InternetGuru\LaravelUser\Support\InstanceMemberships` (`add`, `changeRole`, `remove`, `request`, `approve`, `decline`, `invite`, `revoke`, `accept`), never by writing `user_instance_roles` directly: it locks the instance, checks the acting user's role again and keeps the last `MANAGER`. `add()` without an acting user is how the application makes the first manager. It throws `InstanceMembershipException` with a message for the user.
- Hang cleanup after a member leaves on the `InstanceMemberRemoved` event (`$event->membership`), fired after commit.
- Authorize with `Gate::authorize('manageMembers', [UserInstanceRole::class, $restaurant])` (`UserInstancePolicy`: `manageMembers`, `invite`, `requestToJoin`). In the application's own policies, check the role in the instance the model belongs to.
- UI: `<x-ig-user::instance-members :instance="…" />` (members, requests, invitations; shows nothing to who may not manage them), `<x-ig-user::instance-request :instance="…" />` or with `:action` and the application's own field in the slot, `<x-ig-user::instance-roles />` (one's own memberships with a way to leave, already on the user detail), and the `instances.*` routes built with `Instances::route('members.index', $restaurant)`. Import `ig::user/instances` in `app.scss`.
- Invitations and requests are limited (`instance_invitation_recipient_limit`, `instance_invitation_instance_limit`, `instance_request_max_waiting`, `instance_request_days`) and pruned daily after `instance_prune_days`; the scheduler must run. Deleting the account of an instance's last `MANAGER` throws `InstanceMembershipException`.
- With the feature on, the role in the whole application is shown only to administrators (`/roles`, user detail, user menu); don't show it to members elsewhere either. A request to an instance without a manager goes to the application's administrators.
- Name the instance roles for the domain in `lang/vendor/ig-user/<locale>/user.php` as `'instance-roles.manager' => 'Owner'`; render them with `formatInstanceRoleLabel($role)` or `Instances::roleLabel($role)`.
- Keep the instance a request works in, and anything derived from it, in the scoped `InstanceContext` (`setCurrent()`, `current()`), never in a static property or a singleton.
- Tests: `UserTests::registerInstances(fn () => Restaurant::factory()->create())`.

## Sign-in and locale

- Routes: `login`, `logout`, `pin-login.*`, `socialite.action` / `socialite.callback`, `users.index`, `users.show`, `users.update`, `users.sign-out-others`, `users.sign-out-everywhere`, `role-list`.
- `AUTH_LOGIN_ENABLED=false` turns every way in into a 404 while keeping the routes registered. `AUTH_DEMO=true` lists users for one-click sign-in. `AUTH_MERGE_ENABLED=true` allows merging accounts.
- An *automatic account* (`created_by === id`, `logged_at` null) was created by the system and never signed in to; demo lists and `User::summary()` leave it out.
- In laravel-common's safe mode no account is opened (`User::newAccountRefusal()` tells why) and account edits, invitations, role requests and provider links are paused. Add the `PauseInSafeMode` middleware to the application's own routes that change accounts.
- `logout` ends only the current device. To end an account's other devices, use `InternetGuru\LaravelUser\Support\DeviceSignIns::signOutOthers()` (the button on the user detail), and another person's all with `signOutEverywhere()`; `auth()->logout()` ends one's own everywhere.
- The `SetAppLocale` middleware extends laravel-common's and picks the locale from `?lang=`, the user's `lang` column, the session, `Accept-Language`, then `app.locale`. `LANG_DOMAINS` maps languages to domains. Don't set the locale by hand in controllers.
- The package requires `session.expire_on_close = true` and `session.lifetime = 120`, and throws in debug mode otherwise.

## Views and assets

- Components: `<x-ig-user::buttons action="login|register|connect" />`, `<x-ig-user::user-menu />`, `<x-ig-user::pin-input />`, `<x-ig-user::system-notice />` (the application's message in `sysMessage`, styled by `sysMessageType`: `info` by default, or `success`, `warning`, `danger`, and named by `sysMessageLabel`; further messages go to `notices`, never joined into one).
- Views are namespaced `ig-user::`, overridden in `resources/views/vendor/ig-user`. Translations are overridden in `lang/vendor/ig-user`.
- Sass partials come from `ig::user/…` (variables, socialites, user-detail, pin-input, pin-login, role-list, instances), and JS from `import 'ig::user-js'`, which registers the `mergeSearch` Alpine component and loads the add-to-homescreen guide; an application that does not show `<x-ig-user::system-notice />` may import `ig::user-js/merge-search` (then register `mergeSearch` itself) and `ig::user-js/add-to-homescreen` separately, to load the guide only where its own trigger is.
- Per-user settings: `$user->setPreference($key, $value)` and `$user->getPreference($key, $default)`.

## Tests

- Create accounts with the application's `UserFactory` and its role state (e.g. `User::factory()->withRole(User::roles()::OPERATOR)->create()`), not by setting the `role` column by hand.
- The shared tests cover sign-in and the user screens: `UserTests::register(demo: …)` in a feature test file and `UserTests::registerBrowser(demo: …)` in `tests/Browser`, once per mode the application runs in (`InternetGuru\LaravelUser\Testing`). Don't rewrite those checks in the application.
