(() => {
    const dialog = document.getElementById('legal-directory');
    const trigger = document.querySelector('[aria-controls="legal-directory"]');
    const search = dialog.querySelector('input');
    const results = dialog.querySelector('.legal-results');
    const normalize = text => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

    function filter() {
        const terms = normalize(search.value.trim()).split(/\s+/);
        let count = 0;
        results.querySelectorAll('section').forEach(group => {
            const category = group.querySelector('h3').textContent;
            const before = count;
            group.querySelectorAll('a').forEach(link => {
                const text = normalize(category + ' ' + link.textContent);
                link.hidden = !terms.every(term => text.includes(term));
                if (!link.hidden) count++;
            });
            group.hidden = before === count;
        });
        results.querySelector('[role="status"]').textContent = count ? '' : 'Sin resultados. Prueba con otro nombre o tema.';
        results.scrollTop = 0;
    }

    trigger.addEventListener('keydown', event => {
        if (event.key === ' ') {
            event.preventDefault();
            trigger.click();
        }
    });
    trigger.addEventListener('click', event => {
        event.preventDefault();
        event.stopPropagation();
        search.value = '';
        filter();
        dialog.showModal();
    });
    search.addEventListener('input', filter);
    dialog.querySelector('button').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
})();
