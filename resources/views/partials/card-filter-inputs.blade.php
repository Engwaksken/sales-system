{{-- Keeps a filter switched on by a statistics card (e.g. ?active=1, ?status=pending)
     when the search / period form is submitted. --}}
@foreach($keys as $cardFilterKey)
    @if(filled(request($cardFilterKey)) && ! is_array(request($cardFilterKey)))
        <input type="hidden" name="{{ $cardFilterKey }}" value="{{ request($cardFilterKey) }}">
    @endif
@endforeach
