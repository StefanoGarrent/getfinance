@props(['empty' => false])
{{-- Pencarian barang untuk satu baris; dipakai di dalam x-data itemRows. --}}
<input class="input" type="text" autocomplete="off" role="combobox" aria-label="Barang" placeholder="Ketik kode atau nama" :aria-expanded="open === row.key" x-model="row.search"
       @focus="open = row.key; active = 0; $el.select()" @input="open = row.key; active = 0" @blur="leave(row)"
       @keydown.arrow-down.prevent="move(row, 1)" @keydown.arrow-up.prevent="move(row, -1)" @keydown.enter.prevent="enter(row)" @keydown.escape="open = null">
<ul x-show="open === row.key" x-cloak role="listbox" class="absolute top-full z-20 mt-1 max-h-64 w-full min-w-64 overflow-y-auto rounded-xl border border-line bg-white p-1.5 text-sm shadow-lg">
    <template x-for="(item, n) in (open === row.key ? matches(row) : [])" :key="item.id">
        <li role="option" :data-active="n === active" :aria-selected="n === active" class="cursor-pointer rounded-lg px-2.5 py-1.5" :class="n === active && 'bg-cream'" @mouseenter="active = n" @mousedown.prevent="pick(row, item)" x-text="item.label"></li>
    </template>
    <li class="px-2.5 py-1.5 text-muted" x-show="open === row.key && !matches(row).length">{{ $empty ? 'Belum ada barang. Tambahkan dulu di menu Barang.' : 'Barang tidak ditemukan.' }}</li>
</ul>
