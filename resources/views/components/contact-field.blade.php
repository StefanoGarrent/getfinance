@props(['side', 'contacts', 'document', 'fixed' => false, 'contact' => null])
<x-field name="contact_id" :label="$side->kontak()" required>
    @if ($fixed && $contact)<input type="hidden" name="contact_id" value="{{ $contact->id }}"><input class="input" value="{{ $contact->name }}" readonly aria-label="{{ $side->kontak() }}">
    @else<select id="contact_id" name="contact_id" class="input" required><option value="">Pilih {{ mb_strtolower($side->kontak()) }}</option>@foreach ($contacts as $c)<option value="{{ $c->id }}" @selected((string) old('contact_id', $document->contact_id) === (string) $c->id)>{{ $c->name }}</option>@endforeach</select>@endif
</x-field>
