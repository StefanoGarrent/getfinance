import Alpine from 'alpinejs';

window.Alpine = Alpine;

/** "Rp 1.500.000,00" menjadi "1500000". Angka di belakang koma dibuang karena pembukuan memakai rupiah bulat. */
const digits = (text) => String(text ?? '').replace(/,\d*$/, '').replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 15);
const grouped = (value) => digits(value).replace(/\B(?=(\d{3})+(?!\d))/g, '.');

/** Tulis ulang isian dengan titik ribuan tanpa memindahkan kursor. */
function formatInput(input) {
    const after = input.value.slice(input.selectionStart).replace(/\D/g, '').length;
    input.value = grouped(input.value);
    let position = input.value.length;
    for (let left = after; left > 0 && position > 0; position--) {
        if (/\d/.test(input.value[position - 1])) left--;
    }
    if (document.activeElement === input) input.setSelectionRange(position, position);
    return digits(input.value);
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
