// Gestiona la navegación del botón de creación de las barras de herramientas.
document.addEventListener('click', (event) => {
    const button = event.target.closest('.btn-add[data-create-url]');
    if (!button) return;

    const url = button.dataset.createUrl;
    if (url) {
        window.location.href = url;
    }
});


// Carga las opciones del selector dependiente sin recargar la página.
const dynamicSelectRequests = new WeakMap();

document.addEventListener('change', async (event) => {
    const sourceSelect = event.target.closest('select[data-load-options-url]');
    if (!sourceSelect) return;

    const form = sourceSelect.closest('form');
    const targetName = sourceSelect.dataset.targetSelect;
    const targetSelect = form?.elements.namedItem(targetName);
    if (!form || !targetSelect || targetSelect.tagName !== 'SELECT') return;

    const selectedId = sourceSelect.value;

    // Limpiar la liga anterior inmediatamente.
    targetSelect.replaceChildren(new Option('Cargando ligas...', ''));
    targetSelect.value = '';
    targetSelect.disabled = true;

    const previousRequest = dynamicSelectRequests.get(sourceSelect);
    if (previousRequest) previousRequest.abort();

    if (!selectedId) {
        targetSelect.replaceChildren(new Option('Primero selecciona un organismo', ''));
        return;
    }

    const controller = new AbortController();
    dynamicSelectRequests.set(sourceSelect, controller);

    try {
        const url = new URL(sourceSelect.dataset.loadOptionsUrl, window.location.href);
        url.searchParams.set('organismo_id', selectedId);

        const response = await fetch(url.toString(), {
            method: 'GET',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' },
            signal: controller.signal
        });

        if (!response.ok) {
            throw new Error('No fue posible consultar las ligas del organismo.');
        }

        const data = await response.json();
        if (!data.success || !Array.isArray(data.options)) {
            throw new Error(data.message || 'La respuesta de ligas no es válida.');
        }

        // Ignorar respuestas de una selección anterior.
        if (dynamicSelectRequests.get(sourceSelect) !== controller) return;

        targetSelect.replaceChildren(new Option(
            data.options.length ? 'Selecciona una liga' : 'Este organismo no tiene ligas disponibles',
            ''
        ));

        data.options.forEach((liga) => {
            targetSelect.add(new Option(liga.nombre, liga.id));
        });

        targetSelect.disabled = data.options.length === 0;
    } catch (error) {
        if (error.name === 'AbortError') return;
        targetSelect.replaceChildren(new Option('Error al cargar las ligas', ''));
        console.error(error);
    } finally {
        if (dynamicSelectRequests.get(sourceSelect) === controller) {
            dynamicSelectRequests.delete(sourceSelect);
        }
    }
});
