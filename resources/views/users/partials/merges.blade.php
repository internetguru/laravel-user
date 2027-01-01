<p class="text-muted">@lang('ig-user::user.merges-info')</p>
<dl class="mb-0 mt-3">
    @forelse ($user->mergedUsers() as $mergedUser)
        <dt>{{ $mergedUser->name }}</dt>
        <dd class="mb-3">
            {{ $mergedUser->email }}
            @if ($pausedHint)
                <x-ig::inactive :hint="$pausedHint" class="btn btn-link ms-2">@lang('ig-user::user.unmerge')</x-ig::inactive>
            @else
                <x-ig::form class="editable-skip d-inline" :recaptcha="false" :action="route('users.unmerge', $user)">
                    <input type="hidden" name="merge_user_id" value="{{ $mergedUser->id }}" />
                    <button type="submit" class="btn btn-link link-danger ms-2">@lang('ig-user::user.unmerge')</button>
                </x-ig::form>
            @endif
        </dd>
    @empty
        <p class="text-muted">@lang('ig-user::user.merges-empty')</p>
    @endforelse
</dl>
@php
    // One row over the inline limit is enough to tell whether the whole list still
    // fits in the page or the picker has to search the server instead. Above it
    // nothing travels with the page: every keystroke searches the server.
    $mergeInlineLimit = (int) config('ig-user.merge_inline_limit', 100);
    $mergeCandidates = $user::mergeCandidateOptions($user, limit: $mergeInlineLimit + 1);
    $mergeSearchUrl = count($mergeCandidates) > $mergeInlineLimit
        ? route('users.merge-candidates', $user)
        : null;
    $mergeCandidates = $mergeSearchUrl ? [] : $mergeCandidates;
    // A list that already fits is simply shown: there is nothing to search through
    $mergeShowSearch = $mergeSearchUrl || count($mergeCandidates) > $user::MERGE_CANDIDATES_SHOWN;
@endphp
@if ($mergeSearchUrl || count($mergeCandidates))
    {{-- The candidates are drawn by Alpine, where the application starts no tooltips, so the heading tells the reason --}}
    <h3 class="h3 mb-3 mt-3 fw-normal">@lang('ig-user::user.merge')@if ($pausedHint)@include('ig-common::components.partials.input-tooltip', ['text' => $pausedHint])@endif</h3>
    <x-ig::form class="editable-skip" :recaptcha="false" :action="route('users.merge', $user)">
        <div
            @class(['merge-search', 'merge-search-static' => ! $mergeShowSearch])
            x-data="mergeSearch(@js($mergeCandidates), @js($mergeSearchUrl), @js($user::MERGE_CANDIDATES_SHOWN))"
        >
            @if ($mergeShowSearch)
                <input
                    type="search"
                    class="form-control"
                    autocomplete="off"
                    aria-controls="merge-candidate-list"
                    aria-label="@lang('ig-user::user.merges-select')"
                    placeholder="@lang('ig-user::user.merges-search')"
                    x-model="search"
                    x-on:input="onInput()"
                    x-on:keydown.arrow-down.prevent="move(1)"
                    x-on:keydown.arrow-up.prevent="move(-1)"
                    x-on:keydown.enter.prevent="addActive()"
                />
            @endif
            {{-- Fixed height for as many rows as the search shows, so nothing below it jumps --}}
            <ul class="merge-candidate-list" id="merge-candidate-list" role="listbox" aria-live="polite">
                <template x-for="(candidate, index) in visible" :key="candidate.id">
                    <li
                        class="merge-candidate"
                        role="option"
                        :class="{ active: index === active, merged: candidate.merged }"
                        :aria-selected="index === active"
                        x-on:mouseenter="active = index"
                    >
                        <span class="merge-candidate-name" x-text="candidate.name"></span>
                        <span class="merge-candidate-email" x-text="candidate.email"></span>
                        {{-- An account already in the group keeps its row, greyed out --}}
                        <button
                            type="submit"
                            class="btn btn-sm btn-primary merge-candidate-add"
                            name="merge_user_id"
                            :value="candidate.id"
                            :data-index="index"
                            :disabled="candidate.merged || @js((bool) $pausedHint)"
                        >
                            <span x-show="! candidate.merged">@lang('ig-user::user.merges-add')</span>
                            <span x-show="candidate.merged" x-cloak>@lang('ig-user::user.merges-added')</span>
                        </button>
                    </li>
                </template>
                {{-- Without a search box the list always has rows, so none of the notes can apply --}}
                @if ($mergeShowSearch)
                    <li class="merge-candidate-note" x-show="note === 'loading'">
                        <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                        @lang('ig-user::user.merges-loading')
                    </li>
                    <li class="merge-candidate-note" x-show="note === 'hint'">@lang('ig-user::user.merges-hint')</li>
                    <li class="merge-candidate-note" x-show="note === 'none'">@lang('ig-user::user.merges-none')</li>
                    <li class="merge-candidate-note" x-show="note === 'more'">@lang('ig-user::user.merges-more')</li>
                @endif
            </ul>
        </div>
    </x-ig::form>
@endif
