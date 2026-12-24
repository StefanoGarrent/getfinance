@props(['action', 'confirm', 'label' => 'Hapus'])
<form method="post" action="{{ $action }}" onsubmit="return confirm(@js($confirm))" class="inline">
    @csrf @method('DELETE')
    <button class="btn btn-sm btn-danger">{{ $label }}</button>
</form>
