@props(['id'])
<div class="secret-field">
    <input type="password" id="{{ $id }}" {{ $attributes }}>
    <button type="button" class="secret-toggle" aria-controls="{{ $id }}" aria-label="Show password" title="Show password">
        <svg viewBox="0 0 24 24" aria-hidden="true">
            <path d="M2 12Q12-4 22 12 12 28 2 12Z"/>
            <circle cx="12" cy="12" r="3"/>
            <path class="strike" d="M3 3l18 18" visibility="hidden"/>
        </svg>
    </button>
</div>
