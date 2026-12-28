@if($account?->id)
    <div class="local-actions" data-account-id="{{ $account->id }}">
        <button type="button" class="local-action local-follow" data-local-action="follow" aria-pressed="false" aria-label="Follow" title="Follow">
            Follow
        </button>
    </div>
@endif
