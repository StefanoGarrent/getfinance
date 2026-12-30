import Alpine from 'alpinejs';

window.Alpine = Alpine;

/** "Rp 1.500.000,00" menjadi "1500000"; dengan places 4, "1.250,5" menjadi "1250.5". */
function clean(text, places = 0) {
    text = String(text ?? '');
    if (/^\d+\.\d+$/.test(text) && !/^\d{1,3}\.\d{3}$/.test(text)) text = text.replace('.', ','); // "2.5" hasil tempel
    const [whole, ...rest] = text.split(',');
    const int = whole.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 15);
    const fraction = places ? rest.join('').replace(/\D/g, '').slice(0, places) : '';
    return fraction ? `${int || 0}.${fraction}` : int;
}
const digits = (text) => clean(text);

/** "1250.5" menjadi "1.250,5". Nol di ujung pecahan dari database dibuang. */
function grouped(value) {
    const [int, fraction = ''] = String(value ?? '').split('.');
    const rest = fraction.replace(/0+$/, '');
    return digits(int).replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (rest ? `,${rest}` : '');
}

/** Tulis ulang isian dengan titik ribuan tanpa memindahkan kursor. */
function formatInput(input, places = 0, event = null) {
    if (places && event?.data === '.') { // titik di papan angka dianggap koma
        const at = input.selectionStart;
        input.setRangeText(',', at - 1, at, 'end');
    }
    const after = input.value.slice(input.selectionStart).replace(/[^\d,]/g, '').length;
    const raw = clean(input.value, places);
    const typed = places && input.value.includes(',') ? `,${input.value.split(',').slice(1).join('').replace(/\D/g, '').slice(0, places)}` : (raw.includes('.') ? `,${raw.split('.')[1]}` : '');
    input.value = grouped(raw.split('.')[0] || (typed ? '0' : '')) + typed;
    let position = input.value.length;
    for (let left = after; left > 0 && position > 0; position--) {
        if (/[\d,]/.test(input.value[position - 1])) left--;
    }
    if (document.activeElement === input) input.setSelectionRange(position, position);
    return raw;
}

Alpine.data('money', (value) => ({
    raw: digits(value),
    init() { this.$refs.view.value = grouped(this.raw); },
    type(event) { this.raw = formatInput(event.target); },
}));

/** Baris rincian dokumen. columns adalah nama kolom angkanya. */
Alpine.data('lines', (rows, columns, minimum = 1) => ({
    rows: [],
    init() {
        this.rows = rows.map((row) => this.blank(row));
        while (this.rows.length < minimum) this.add();
    },
    blank(row = {}) {
        const line = { key: Math.random(), account_id: String(row.account_id ?? ''), memo: row.memo ?? '' };
        columns.forEach((c) => { line[c] = digits(row[c]) === '0' ? '' : digits(row[c]); });
        return line;
    },
    add() { this.rows.push(this.blank()); },
    remove(index) {
        this.rows.splice(index, 1);
        if (this.rows.length < minimum) this.add();
    },
    type(row, column, event) { row[column] = formatInput(event.target); },
    sum(column) { return this.rows.reduce((total, row) => total + Number(row[column] || 0), 0); },
    grouped,
    money(value) { return (value < 0 ? '-' : '') + 'Rp ' + grouped(Math.abs(value)); },
}));

/** Pembayaran, penerimaan, dan reimburse: pilih keperluan, jurnalnya terbentuk sendiri. */
Alpine.data('cashForm', ({ rows, names, cash, account, incoming, other }) => ({
    rows: [],
    account,
    init() {
        this.rows = rows.map((row) => this.blank(row));
        if (!this.rows.length) this.add();
    },
    blank(row = {}) { return { key: Math.random(), pilih: row.pilih ?? '', memo: row.memo ?? '', amount: digits(row.amount) }; },
    add() { this.rows.push(this.blank()); },
    remove(index) {
        this.rows.splice(index, 1);
        if (!this.rows.length) this.add();
    },
    type(row, event) { row.amount = formatInput(event.target); },
    total() { return this.rows.reduce((sum, row) => sum + Number(row.amount || 0), 0); },
    /** Sama dengan yang ditulis server; debit selalu di atas. */
    journal() {
        const lines = this.rows.filter((row) => names[row.pilih] && Number(row.amount)).map((row) => ({ name: names[row.pilih], [incoming ? 'credit' : 'debit']: Number(row.amount) }));
        const balance = other ?? cash[this.account];
        if (!lines.length || !balance) return [];
        const sum = lines.reduce((total, line) => total + (line.debit ?? line.credit), 0);
        return incoming ? [{ name: balance, debit: sum }, ...lines] : [...lines, { name: balance, credit: sum }];
    },
    grouped,
}));

/** Baris barang dengan pencarian barang. Dipakai dokumen stok dan jual beli. */
const itemRows = ({ rows, items, levels = {}, warehouse, extra = () => ({}) }) => ({
    rows: [],
    warehouse: String(warehouse ?? ''),
    open: null,
    active: 0,
    init() {
        this.byId = Object.fromEntries(items.map((item) => [String(item.id), item]));
        this.rows = rows.map((row) => this.blank(row));
        if (!this.rows.length) this.add();
    },
    blank(row = {}) {
        const item = this.byId[String(row.item_id ?? '')];
        const plain = (value) => (value === null || value === undefined || value === '' ? '' : String(value).replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, ''));
        return { key: Math.random(), item_id: item ? String(item.id) : '', search: item?.label ?? '', unit: row.unit || item?.unit || '', qty: plain(row.qty), unit_cost: plain(row.unit_cost), ...extra(row, plain) };
    },
    add() { this.rows.push(this.blank()); },
    remove(index) {
        this.rows.splice(index, 1);
        if (!this.rows.length) this.add();
    },
    matches(row) {
        const current = this.byId[row.item_id]?.label;
        const words = row.search === current ? [] : row.search.toLowerCase().split(/\s+/).filter(Boolean);
        return items.filter((item) => words.every((word) => item.label.toLowerCase().includes(word))).slice(0, 30);
    },
    pick(row, item) {
        row.item_id = String(item.id);
        row.search = item.label;
        row.unit = item.unit;
        if ('price' in row) row.price = this.suggest(row);
        this.open = null;
    },
    move(row, step) {
        const total = this.matches(row).length;
        this.open = row.key;
        this.active = total ? (this.active + step + total) % total : 0;
        this.$nextTick(() => document.querySelector('[data-active="true"]')?.scrollIntoView({ block: 'nearest' }));
    },
    enter(row) {
        const item = this.open === row.key && this.matches(row)[this.active];
        if (item) this.pick(row, item);
    },
    leave(row) {
        if (this.open === row.key) this.open = null;
        if (row.search.trim() === '') { row.item_id = ''; row.unit = ''; }
        row.search = this.byId[row.item_id]?.label ?? '';
    },
    unitsOf(row) {
        const item = this.byId[row.item_id];
        return item ? [item.unit, ...item.units] : [];
    },
    stock(row) {
        return row.item_id && this.warehouse ? `${levels[this.warehouse]?.[row.item_id] ?? 0} ${this.byId[row.item_id].unit}` : '';
    },
    loadStock() {
        const have = new Set(this.rows.map((row) => row.item_id));
        const extra = Object.keys(levels[this.warehouse] ?? {}).filter((id) => this.byId[id] && !have.has(id)).map((item_id) => this.blank({ item_id }));
        this.rows = [...this.rows.filter((row) => row.item_id), ...extra.sort((a, b) => a.search.localeCompare(b.search))];
        if (!this.rows.length) this.add();
    },
    type(row, column, event) { row[column] = formatInput(event.target, 4, event); },
    value(row) { return Math.round(Number(row.qty || 0) * Number(row.unit_cost || 0)); },
    total() { return this.rows.reduce((sum, row) => sum + this.value(row), 0); },
    grouped,
});

Alpine.data('itemLines', (config) => itemRows(config));

/** "10%" atau "5.000" menjadi potongan rupiah. */
function discountOf(text, from) {
    text = String(text ?? '').replace(/\s/g, '');
    if (!text) return 0;
    if (text.endsWith('%')) return Math.min(from, Math.round(from * Number(text.slice(0, -1).replace(',', '.')) / 100) || 0);
    return Math.min(from, Number(digits(text)) || 0);
}

/** Baris pesanan, pengiriman, dan faktur. Baris dari dokumen asal terkunci barang dan satuannya. */
Alpine.data('tradeLines', (config) => {
    const base = itemRows({
        ...config,
        extra: (row, plain) => ({
            order_line_id: row.order_line_id ?? '', shipment_line_id: row.shipment_line_id ?? '', account_id: String(row.account_id ?? ''),
            kind: row.account_id ? 'account' : 'item', locked: !!row.locked, goods: !!row.goods, label: row.label ?? '', max: plain(row.max),
            source_line: row.invoice_line_id || row.shipment_line_id || '', tax_id: String(row.tax_id ?? (row.locked || row.saved ? '' : config.tax ?? '')), description: row.description ?? '', describe: !!row.description, price: plain(row.price), discount: row.discount ? showDiscount(row.discount) : '',
        }),
    });
    return {
        ...base,
        discount: config.discount ? showDiscount(config.discount) : '',
        inclusive: !!config.inclusive,
        level: config.levels?.contacts?.[config.contact] ?? null,
        /** Harga yang belum diubah tangan mengikuti tingkat harga pelanggan yang baru dipilih. */
        contactChanged(id) {
            if (!config.levels) return;
            const untouched = this.rows.filter((row) => !row.locked && row.item_id && (!row.price || row.price === this.suggest(row)));
            this.level = config.levels.contacts[id] ?? null;
            untouched.forEach((row) => { row.price = this.suggest(row); });
        },
        suggest(row) {
            const item = this.byId[row.item_id];
            const price = Number(config.levels?.prices?.[this.level]?.[row.item_id] ?? item?.price ?? 0) * (item?.factors?.[row.unit] ?? 1);
            return price ? String(Math.round(price * 10000) / 10000) : '';
        },
        unitChanged(row) { row.price = this.suggest(row) || row.price; },
        addAccount() { this.rows.push(this.blank({ account_id: ' ', qty: '1' })); this.rows.at(-1).account_id = ''; this.rows.at(-1).describe = true; },
        amount(row) {
            const gross = Math.round(Number(row.qty || 0) * Number(row.price || 0));
            return gross - discountOf(row.discount, gross);
        },
        subtotal() { return this.rows.reduce((sum, row) => sum + this.amount(row), 0); },
        cut() { return discountOf(this.discount, this.subtotal()); },
        /** Pajak per tarif, dihitung sama seperti di server. */
        taxes() {
            const subtotal = this.subtotal();
            const share = subtotal ? (subtotal - this.cut()) / subtotal : 0;
            return (config.taxes ?? []).map((tax) => {
                const base = this.rows.filter((row) => row.tax_id === String(tax.id)).reduce((sum, row) => sum + this.amount(row), 0) * share;
                return { id: tax.id, name: tax.name, amount: Math.round(this.inclusive ? base * tax.factor / (1 + tax.factor) : base * tax.factor) };
            }).filter((tax) => tax.amount);
        },
        grandTotal() { return this.subtotal() - this.cut() + (this.inclusive ? 0 : this.taxes().reduce((sum, tax) => sum + tax.amount, 0)); },
        needsWarehouse() { return this.rows.some((row) => !row.shipment_line_id && row.kind === 'item' && (row.locked ? row.goods : this.byId[row.item_id]?.goods)); },
    };
});
const showDiscount = (text) => (String(text).endsWith('%') ? String(text).replace('.', ',') : grouped(text));

/** Pembayaran: uang dibagi ke faktur, sisanya menjadi uang muka. */
Alpine.data('allocation', ({ amount, rows, spread, rates = {}, withholding = '' }) => ({
    withholding,
    amount: digits(amount),
    rows: rows.map((row) => ({ ...row, amount: digits(row.amount), discount: digits(row.discount), withheld: digits(row.withheld) })),
    type(event) {
        this.amount = formatInput(event.target);
        if (spread) this.fill();
    },
    put(row, column, event) { row[column] = formatInput(event.target); },
    fill() {
        let left = Number(this.amount || 0);
        this.rows.forEach((row) => {
            const part = Math.max(0, Math.min(left, row.due - Number(row.discount || 0) - Number(row.withheld || 0)));
            row.amount = part ? String(part) : '';
            left -= part;
        });
    },
    /** Hitung PPh faktur yang dibayar. Jika uangnya diketik sebelum dipotong, uangnya ikut dikurangi. */
    withhold() {
        const rate = rates[this.withholding] ?? 0;
        this.rows.forEach((row) => {
            const paid = Number(row.amount || 0);
            const before = Number(row.withheld || 0);
            if (!paid && !before) return;
            const room = row.due - Number(row.discount || 0);
            const held = Math.min(room, Math.max(0, Math.floor(row.base * rate / 100 + 1e-6) - row.taken));
            const next = Math.min(paid + before, room - held); // sebelum dan sesudah ganti tarif, jumlah yang dilunasi tetap
            this.amount = String(Math.max(0, Number(this.amount || 0) + next - paid));
            row.amount = next ? String(next) : '';
            row.withheld = held ? String(held) : '';
        });
    },
    held() { return this.withholding ? this.rows.reduce((sum, row) => sum + Number(row.withheld || 0), 0) : 0; },
    used() { return this.rows.reduce((sum, row) => sum + Number(row.amount || 0), 0); },
    rest() { return Number(this.amount || 0) - this.used(); },
    money(value) { return (value < 0 ? '-' : '') + 'Rp ' + (grouped(Math.abs(value)) || 0); },
    grouped,
}));


/** Rekonsiliasi: pilih baris buku dan mutasi bank yang jumlahnya sama. */
Alpine.data('matcher', (book, bank) => ({
    book: [],
    bank: [],
    sum(side) { return (side === 'book' ? this.book : this.bank).reduce((sum, id) => sum + (side === 'book' ? book : bank)[id], 0); },
    all(side, on) { this[side] = on ? Object.keys(side === 'book' ? book : bank) : []; },
    gap() { return this.sum('book') - this.sum('bank'); },
    ready() { return this.book.length > 0 && (this.bank.length === 0 || this.gap() === 0); },
    money(value) { return (value < 0 ? '-' : '') + 'Rp ' + (grouped(Math.abs(value)) || 0); },
}));

/** Harga khusus per barang. */
Alpine.data('priceList', (items) => ({
    items,
    query: '',
    shown() {
        const words = this.query.toLowerCase().split(/\s+/).filter(Boolean);
        return this.items.filter((item) => words.every((word) => item.label.toLowerCase().includes(word))).slice(0, 300);
    },
    type(item, event) { item.price = formatInput(event.target, 4, event); },
    json() { return JSON.stringify(Object.fromEntries(this.items.filter((item) => item.price).map((item) => [item.id, item.price]))); },
    grouped,
}));

/** Anggaran 12 bulan satu akun. */
Alpine.data('budget', (months) => ({
    months: months.map(digits),
    yearly: '',
    type(event) { return formatInput(event.target); },
    total() { return this.months.reduce((sum, month) => sum + Number(month || 0), 0); },
    spread() {
        const year = Number(this.yearly || 0);
        const part = Math.floor(year / 12);
        this.months = this.months.map((_, i) => String(i === 11 ? year - part * 11 : part));
    },
    init() { this.yearly = String(this.total() || ''); this.$refs.year.value = grouped(this.yearly); },
    grouped,
}));

/** Kelompok menu yang bisa dilipat. Kelompok halaman yang sedang dibuka selalu tampil. */
Alpine.data('menuGroup', (name, here) => ({
    show: true,
    init() { this.show = here || localStorage.getItem(`menu:${name}`) !== 'tutup'; },
    toggle() {
        this.show = !this.show;
        localStorage.setItem(`menu:${name}`, this.show ? 'buka' : 'tutup');
    },
}));

/** Angka dengan koma, misalnya harga satuan atau stok minimum. */
Alpine.data('decimal', (value) => ({
    raw: '',
    init() {
        this.raw = String(value ?? '').replace(/(\.\d*?)0+$/, '$1').replace(/\.$/, '');
        this.$refs.view.value = grouped(this.raw);
    },
    type(event) { this.raw = formatInput(event.target, 4, event); },
}));

Alpine.start();

// Cegah catatan ganda karena tombol simpan ditekan dua kali.
document.addEventListener('submit', (event) => {
    if (event.defaultPrevented) return;
    const form = event.target;
    if (form.dataset.sent) {
        event.preventDefault();
        return;
    }
    form.dataset.sent = '1';
});

// Tombol kembali browser dapat menampilkan halaman lama; izinkan formulir dikirim lagi.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-sent]').forEach((form) => delete form.dataset.sent);
});
