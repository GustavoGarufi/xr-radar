@php
    $items = $items ?? [];
@endphp
@if($items !== [])
    <nav class="section-nav" data-section-nav aria-label="{{ $label ?? 'Page sections' }}">
        <ul>
            @foreach($items as $item)
                <li>
                    <a href="{{ $item['href'] }}" data-section-link @if(! empty($item['current'])) aria-current="page" @endif>{{ $item['label'] }}</a>
                </li>
            @endforeach
        </ul>
    </nav>
@endif
