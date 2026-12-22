// Filter already-rendered catalog or team entries. No requests or form submissions.
document.querySelectorAll('[data-directory]').forEach(panel => {
    const search = panel.querySelector('input[type="search"]');
    const filter = panel.querySelector('select');
    const reset = panel.querySelector('.list-reset');
    const entries = [...panel.querySelectorAll('[data-group]')];
    const results = panel.querySelector('[data-results]');
    const count = panel.querySelector('[data-count]');
    const empty = panel.querySelector('.empty');
    const original = count.textContent;

    function update() {
        const term = search.value.trim().toLowerCase();
        let total = 0;
        entries.forEach(entry => {
            const matches = (!filter.value || entry.dataset.group === filter.value)
                && entry.dataset.search.toLowerCase().includes(term);
            entry.hidden = !matches;
            if (matches) total++;
        });
        reset.hidden = !term && !filter.value;
        count.textContent = reset.hidden ? original : `${total} of ${entries.length}`;
        results.hidden = total === 0;
        empty.hidden = total > 0;
    }

    search.addEventListener('input', update);
    filter.addEventListener('change', update);
    reset.addEventListener('click', () => {
        search.value = filter.value = '';
        update();
        search.focus();
    });
    update();
});
