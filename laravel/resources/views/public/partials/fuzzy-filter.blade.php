@php
    $name = $name ?? '';
    $label = $label ?? '';
    $placeholder = $placeholder ?? '';
    $value = $value ?? '';
    $options = $options ?? [];
    $listId = $name.'-filter-options';
@endphp
<label class="combo" data-fuzzy-filter>
    {{ $label }}
    <input type="hidden" name="{{ $name }}" value="{{ $value }}" data-fuzzy-value>
    <input
        type="text"
        value="{{ $value }}"
        placeholder="{{ $placeholder }}"
        autocomplete="off"
        spellcheck="false"
        role="combobox"
        aria-expanded="false"
        aria-autocomplete="list"
        aria-controls="{{ $listId }}"
        data-fuzzy-input
    >
    <ul class="combo-list" id="{{ $listId }}" role="listbox" hidden data-fuzzy-list>
        @foreach($options as $option)
            <li role="option" data-value="{{ $option }}" @if($value === $option) aria-selected="true" @endif>{{ $option }}</li>
        @endforeach
        <li class="combo-empty" hidden data-fuzzy-empty>No matches</li>
    </ul>
</label>
