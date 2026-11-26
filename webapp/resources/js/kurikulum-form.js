export function initKurikulumForm() {
    const form = document.querySelector('[data-kurikulum-form]');
    if (!form) return;
    const list = form.querySelector('[data-materi-list]');
    const add = form.querySelector('[data-materi-add]');
    const template = form.querySelector('[data-materi-template]');
    const group = (row) => row.querySelector('[data-field="kelompok"]').value;
    function refresh() {
        const rows = [...list.querySelectorAll('[data-materi-row]')];
        let sessions = 0;
        rows.forEach((row, index) => {
            row.querySelector('[data-materi-number]').textContent = index + 1;
            row.querySelectorAll('[data-field]').forEach((field) => {
                const key = field.dataset.field;
                field.name = `materi[${index}][${key}]`;
                field.id = `materi-${index}-${key}`;
                if (key === 'urutan') field.value = index + 1;
            });
            row.querySelectorAll('[data-label]').forEach((label) => {
                label.htmlFor = `materi-${index}-${label.dataset.label}`;
            });
            const peers = rows.filter((item) => group(item) === group(row));
            row.querySelector('[data-materi-action="up"]').disabled = peers[0] === row;
            row.querySelector('[data-materi-action="down"]').disabled = peers.at(-1) === row;
            row.querySelector('[data-materi-action="remove"]').disabled = rows.length === 1;
            sessions += Number(row.querySelector('[data-field="jumlah_sesi"]').value) || 0;
        });
        add.disabled = rows.length >= 100;
        form.querySelector('[data-materi-summary]').textContent = `${rows.length} materi · ${sessions} sesi`;
    }
    add.addEventListener('click', () => {
        if (list.children.length >= 100) return;
        list.append(template.content.cloneNode(true));
        refresh();
        list.lastElementChild.querySelector('[data-field="nama_materi"]').focus();
    });
    list.addEventListener('click', (event) => {
        const button = event.target.closest('[data-materi-action]');
        if (!button) return;
        const row = button.closest('[data-materi-row]');
        const action = button.dataset.materiAction;
        const peers = [...list.querySelectorAll('[data-materi-row]')].filter((item) => group(item) === group(row));
        const position = peers.indexOf(row);
        const target = peers[position + (action === 'up' ? -1 : 1)];
        const moved = (action === 'up' || action === 'down') && target;
        if (action === 'up' && target) target.before(row);
        if (action === 'down' && target) target.after(row);
        if (action === 'remove' && list.children.length > 1) {
            const next = row.nextElementSibling ?? row.previousElementSibling;
            row.remove();
            next.querySelector('[data-field="nama_materi"]').focus();
        }
        refresh();
        if (moved) {
            row.querySelector('[data-field="nama_materi"]').focus();
            const number = row.querySelector('[data-materi-number]').textContent;
            form.querySelector('[data-materi-status]').textContent = `Materi dipindahkan ke urutan ${number}.`;
        }
    });
    list.addEventListener('input', refresh);
    refresh();
}
