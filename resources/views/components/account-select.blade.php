@props(['accounts', 'value' => null, 'empty' => 'Pilih akun'])
<select class="input" {{ $attributes }}>
    <option value="">{{ $empty }}</option>
    @foreach ($accounts->groupBy('group') as $group => $items)
        <optgroup label="{{ \App\Models\Account::GROUPS[$group][0] }}">
            @foreach ($items as $a)<option value="{{ $a->id }}" @selected((string) $value === (string) $a->id)>{{ $a->label() }}</option>@endforeach
        </optgroup>
    @endforeach
</select>
