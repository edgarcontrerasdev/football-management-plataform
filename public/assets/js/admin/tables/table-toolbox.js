// Gestiona la navegación del botón de creación de las barras de herramientas.
document.addEventListener('click', (event) => {
    const button = event.target.closest('.btn-add[data-create-url]');
    if (!button) return;

    const url = button.dataset.createUrl;
    if (url) {
        window.location.href = url;
    }
});


// Actualiza filtros dependientes cuando cambia el selector principal.
document.addEventListener('change', (event) => {
    const select = event.target.closest('select[data-refresh-on-change="true"]');
    if (!select) return;

    const form = select.closest('form');
    if (!form) return;

    const dependentNames = (select.dataset.clearFilters || '')
        .split(',')
        .map(name => name.trim())
        .filter(Boolean);

    dependentNames.forEach((name) => {
        const dependentSelect = form.elements.namedItem(name);
        if (dependentSelect && dependentSelect.tagName === 'SELECT') {
            dependentSelect.value = '';
        }
    });

    form.submit();
});
