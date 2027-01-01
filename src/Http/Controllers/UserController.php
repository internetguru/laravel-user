<?php

namespace InternetGuru\LaravelUser\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use InternetGuru\LaravelCommon\Rules\Phone;
use InternetGuru\LaravelCommon\Rules\Uuid32;
use InternetGuru\LaravelUser\Enums\Role;
use InternetGuru\LaravelUser\Rules\PersonName;
use InternetGuru\LaravelUser\Support\DeviceSignIns;
use InternetGuru\LaravelUser\Support\PermissionSummary;

class UserController extends Controller
{
    private const EDITABLE_FIELDS = ['name', 'email', 'phone', 'role'];

    private const SUBMITTED_FIELD_KEY = 'ig-user.submitted-field';

    /**
     * @return View
     */
    public function index(Request $request, PermissionSummary $summary)
    {
        return view('ig-common::layouts.base', [
            'view' => 'users.index',
            'prefix' => 'ig-user::',
            // The user list has no subtitle; pass it empty so the strict translator is not asked for one.
            'description' => '',
            'props' => $summary->shownTo($request->user()),
        ]);
    }

    /**
     * @return View
     */
    public function show(Request $request, User $user, DeviceSignIns $signIns)
    {
        $refusedField = $this->refusedField($request);
        $refusedValue = $refusedField ? $request->old($refusedField) : null;
        if ($refusedField) {
            // The page shows the error at its field, so the toast must not repeat it
            $request->session()->forget('errors');
        }

        $isOwn = $user->is($request->user());
        $showsDevices = DeviceSignIns::enabled() && ($isOwn || Gate::allows('crud', $user) && Gate::allows('administrate', $user));

        return view('ig-common::layouts.base', [
            'view' => 'users.show',
            'prefix' => 'ig-user::',
            'title' => $isOwn ? __('ig-user::layouts.users.show.own-title') : ($user->name ?: $user->email),
            'props' => [
                'user' => $user,
                'refusedField' => $refusedField,
                'refusedValue' => is_string($refusedValue) ? $refusedValue : '',
                'devices' => $showsDevices ? $signIns->of($user, $request) : null,
            ],
        ]);
    }

    /**
     * @return RedirectResponse
     */
    public function signOutOthers(Request $request, User $user, DeviceSignIns $signIns)
    {
        $guard = auth()->guard();
        /** @var Authenticatable|null $own */
        $own = $guard->user();
        abort_unless(DeviceSignIns::enabled() && $guard instanceof SessionGuard && $own instanceof User && $own->is($user), 403);

        $signIns->signOutOthers($own, $guard, $request);

        return back()->with('success', __('ig-user::user.devices.signed-out'));
    }

    /**
     * @return RedirectResponse
     */
    public function signOutEverywhere(Request $request, User $user, DeviceSignIns $signIns)
    {
        Gate::authorize('crud', $user);
        Gate::authorize('administrate', $user);
        $guard = auth()->guard();
        abort_if(! DeviceSignIns::enabled() || ! $guard instanceof SessionGuard || $user->is($request->user()), 403);

        $signIns->signOutEverywhere($user, $guard);
        Log::info('User signed out everywhere', ['user' => $user->getKey()]);

        return back()->with('success', __('ig-user::user.devices.signed-out-everywhere', ['name' => e($user->name ?: $user->email)]));
    }

    private function refusedField(Request $request): ?string
    {
        $field = $request->session()->get(self::SUBMITTED_FIELD_KEY);
        $errors = $request->session()->get('errors');

        return $field && $errors instanceof ViewErrorBag && $errors->has($field) ? $field : null;
    }

    /**
     * @return RedirectResponse
     */
    public function update(Request $request, User $user)
    {
        // Tells the user detail that an error is from its own form, not from another one with the same field
        $request->session()->flash(self::SUBMITTED_FIELD_KEY, Arr::first(self::EDITABLE_FIELDS, fn (string $field) => $request->has($field)));

        if ($request->has('name')) {
            Gate::authorize('crud', $user);

            return $this->updateName($request, $user);
        }
        if ($request->has('email')) {
            Gate::authorize('crud', $user);
            Gate::authorize('administrate', $user);

            return $this->updateEmail($request, $user);
        }
        if ($request->has('phone')) {
            Gate::authorize('crud', $user);

            return $this->updatePhone($request, $user);
        }
        if ($request->has('role')) {
            $request->validate([
                'role' => ['required', Rule::enum(User::roles())],
            ]);
            $role = User::roles()::from($request->role);
            Gate::authorize('crud', $user);
            Gate::authorize('setRole', [$user, $role->level()]);

            return $this->updateRole($request, $user, $role);
        }

        // unexpected request
        abort(400);
    }

    /**
     * Search the accounts this user may be merged with.
     *
     * Backs the candidate picker on installations too large to embed the whole list in the page.
     * Both subjects of `merge` are this user: the picker itself is only rendered for someone who
     * may merge this account, and every candidate is authorized again on submit.
     *
     * @return JsonResponse
     */
    public function mergeCandidates(Request $request, User $user)
    {
        Gate::authorize('merge', [$user, $user]);

        $request->validate([
            'q' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json(
            User::mergeCandidateOptions($user, $request->string('q')->toString())
        );
    }

    /**
     * Add another account to this user's merged group.
     *
     * @return RedirectResponse
     */
    public function merge(Request $request, User $user)
    {
        $mergeUser = $this->resolveMergeUser($request, $user);

        if ($user->isMergedWith($mergeUser)) {
            // Idempotent: a double submit or a back button should not read as an error
            return back()->with('success', __('ig-user::user.merge.already'));
        }

        $user->mergeWith($mergeUser);

        return back()->with('success', __('ig-user::user.merge.added', ['name' => e($mergeUser->name)]));
    }

    /**
     * Split an account back out of this user's merged group.
     *
     * @return RedirectResponse
     */
    public function unmerge(Request $request, User $user)
    {
        $mergeUser = $this->resolveMergeUser($request, $user);

        if (! $user->isMergedWith($mergeUser)) {
            return back()->with('success', __('ig-user::user.merge.not-merged'));
        }

        $user->unmergeFrom($mergeUser);

        return back()->with('success', __('ig-user::user.merge.removed', ['name' => e($mergeUser->name)]));
    }

    /**
     * Validate and authorize the second subject of a merge operation.
     */
    private function resolveMergeUser(Request $request, User $user): User
    {
        $request->validate([
            'merge_user_id' => ['required', 'string', new Uuid32, 'exists:users,id'],
        ]);

        $mergeUser = User::findOrFail($request->string('merge_user_id')->toString());

        if ($mergeUser->id === $user->id) {
            abort(400);
        }

        Gate::authorize('merge', [$user, $mergeUser]);

        return $mergeUser;
    }

    private function updateName(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:255', new PersonName],
        ]);
        $user->name = $request->name;
        $user->save();

        return back()->with('success', __('ig-user::user.update.name'));
    }

    private function updateEmail(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'email' => 'required|string|email:rfc,dns|max:255|unique:users,email,' . $user->id,
        ], [
            'email.unique' => __('ig-user::user.update.email.unique'),
        ]);
        $user->email = $request->email;
        $user->save();

        return back()->with('success', __('ig-user::user.update.email'));
    }

    private function updatePhone(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'phone' => ['nullable', 'string', 'max:50', new Phone],
        ]);
        $user->phone = $request->phone ?: null;
        $user->save();

        return back()->with('success', __('ig-user::user.update.phone'));
    }

    /**
     * @param  Role  $role
     */
    private function updateRole(Request $request, User $user, $role): RedirectResponse
    {
        $user->role = $role;
        $user->save();

        return back()->with('success', __('ig-user::user.update.role'));
    }
}
