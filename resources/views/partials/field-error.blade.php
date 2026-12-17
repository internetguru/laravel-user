@if ($refusedField === $field)
    <span class="invalid-feedback lh-base" id="user-{{ $field }}-error" data-testid="input-error-{{ $field }}">
        <strong>{{ $errors->first($field) }}</strong>
    </span>
@endif
