@php
    $tipId = 'info-tip-'.substr(sha1(($label ?? 'Info').'|'.($text ?? '')), 0, 10);
@endphp
<span class="info-tip" data-info-tip>
    <button type="button" class="info-tip-trigger" aria-expanded="false" aria-controls="{{ $tipId }}" aria-label="{{ $label ?? 'More information' }}">
        <span aria-hidden="true">ⓘ</span>
    </button>
    <span class="info-tip-popup" id="{{ $tipId }}" role="tooltip">{{ $text }}</span>
</span>
