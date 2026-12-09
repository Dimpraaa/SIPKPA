/** Kalimat kondisi IF, sama dengan ForwardChainingEngine::strukturKondisi di server. */
export function strukturKondisi(logika, rows, label) {
    const syarat = rows.filter((row) => row.fakta).map(({ fakta, operator, nilai, pembanding }) => {
        const [positif, negatif] = label.fakta[fakta] ?? [fakta, fakta];
        if (operator === 'benar' || operator === 'salah') return operator === 'benar' ? positif : negatif;
        const teks = `${positif} ${label.operator[operator] ?? operator}`;
        if (label.tanpaPembanding.includes(operator)) return teks;
        return `${teks} ${pembanding ? label.fakta[pembanding]?.[0] ?? pembanding : nilai || '—'}`;
    });
    const pengantar = syarat.length < 2 ? null
        : logika === 'salah_satu' ? 'Salah satu kondisi berikut terjadi:' : 'Semua syarat berikut terpenuhi:';
    return { pengantar, syarat };
}

export function initAturanForm() {
    const form = document.querySelector('[data-aturan-form]');
    const preview = form?.querySelector('[data-kondisi-pratinjau]');
    if (!preview) return;
    const label = JSON.parse(preview.dataset.label);
    const field = (i, key) => form.elements[`syarat[${i}][${key}]`]?.value ?? '';
    function render() {
        const rows = [];
        for (let i = 0; form.elements[`syarat[${i}][fakta]`]; i++) {
            rows.push({ fakta: field(i, 'fakta'), operator: field(i, 'operator'), nilai: field(i, 'nilai'), pembanding: field(i, 'fakta_pembanding') });
        }
        const { pengantar, syarat } = strukturKondisi(form.elements.logika.value, rows, label);
        const el = (tag, cls, text) => Object.assign(document.createElement(tag), { className: cls, textContent: text ?? '' });
        if (!syarat.length) return preview.replaceChildren(el('span', 'text-slate-600', 'Belum ada syarat.'));
        if (!pengantar) return preview.replaceChildren(el('span', 'kondisi-aturan', syarat[0]));
        const list = el('ul', 'kondisi-syarat');
        list.append(...syarat.map((teks) => el('li', '', teks)));
        const box = el('div', 'kondisi-aturan');
        box.append(el('p', 'kondisi-pengantar', pengantar), list);
        preview.replaceChildren(box);
    }
    form.addEventListener('input', render);
    form.addEventListener('change', render);
}
