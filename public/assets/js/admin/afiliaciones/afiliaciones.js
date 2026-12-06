document.addEventListener('DOMContentLoaded', () => {
    const searchForm = document.getElementById('afiliacion-buscar');
    const createForm = document.getElementById('afiliacion-crear');
    const requestForm = document.getElementById('afiliacion-solicitar');
    const results = document.getElementById('af-resultados');
    const selected = document.getElementById('af-afiliado');
    const csrfToken = document.querySelector('input[name="_csrf_token"]')?.value || '';
    document.querySelectorAll('form[action*="action=responder"]').forEach(form => {
        form.addEventListener('submit', async event => {\n            event.preventDefault();\n            const submitter = event.submitter;\n            if (submitter && submitter.value === 'rechazar' && !window.confirm('¿Rechazar esta solicitud de afiliación?')) return;\n            const data = new FormData(form);\n            if (submitter) data.set(submitter.name, submitter.value);\n            try {\n                const response = await fetch(form.action, {method:'POST', body:data, headers:{'Accept':'application/json'}});\n                const result = await response.json();\n                if (!response.ok || !result.success) throw new Error(result.message || 'No fue posible procesar la solicitud.');\n                const row = form.closest('tr'); if (row) row.remove();\n                window.alert(result.message);\n            } catch (error) { window.alert(error.message); }\n        });\n    });\n    if (!searchForm || !results || !selected) return;

    const escapeHtml = value => String(value ?? '').replace(/[&<>"']/g, ch => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[ch]));
    let people = [];

    searchForm.addEventListener('submit', async event => {
        event.preventDefault();
        const tipo = document.getElementById('af-tipo').value;
        const valor = document.getElementById('af-valor').value.trim();
        if (!valor) return;
        results.innerHTML = '<div class="text-muted small">Buscando...</div>';
        try {
            const response = await fetch('index.php?page=afiliaciones&action=buscar&tipo=' + encodeURIComponent(tipo) + '&valor=' + encodeURIComponent(valor), {headers:{'Accept':'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'No fue posible buscar.');
            people = data.resultados || [];
            selected.innerHTML = '<option value="">Selecciona jugador</option>';
            people.forEach(person => {
                const option = document.createElement('option');
                option.value = person.id;
                option.textContent = [person.nombres, person.apellido_paterno, person.apellido_materno].filter(Boolean).join(' ');
                selected.appendChild(option);
            });
            selected.disabled = !people.length;
            if (!people.length) {
                results.innerHTML = '<div class="alert alert-warning mb-0">No se encontraron coincidencias. Comprueba los datos antes de registrar una ficha nueva.</div>';
                return;
            }
            results.innerHTML = people.map(person => {
                const name = [person.nombres,person.apellido_paterno,person.apellido_materno].filter(Boolean).join(' ');
                const history = person.afiliaciones || [];
                return '<div class="border rounded-3 p-3 mb-2"><div class="fw-semibold">'+escapeHtml(name)+'</div><div class="small text-muted">ID '+escapeHtml(person.id)+' · '+escapeHtml(person.identificador_mascara || 'Identificador verificado')+'</div><hr class="my-2"><div class="small fw-semibold mb-1">Historial visible</div>' +
                    (history.length ? '<ul class="small mb-0 ps-3">'+history.map(item=>'<li>'+escapeHtml(item.liga)+' · '+escapeHtml(item.equipo)+' · '+escapeHtml(item.temporada)+' · '+escapeHtml(item.estado_afiliacion)+'</li>').join('')+'</ul>' : '<div class="small text-muted">Sin afiliaciones previas en tu ámbito.</div>')+'</div>';
            }).join('');
        } catch (error) {
            results.innerHTML = '<div class="alert alert-danger mb-0">'+escapeHtml(error.message)+'</div>';
        }
    });

    if (createForm) createForm.addEventListener('submit', async event => {
        event.preventDefault();
        const formData = new FormData(createForm);
        try {
            const response = await fetch(createForm.action, {method:'POST', body:formData, headers:{'Accept':'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'No fue posible guardar.');
            const option = document.createElement('option');
            option.value = data.afiliado_id;
            option.textContent = [formData.get('nombres'),formData.get('apellido_paterno'),formData.get('apellido_materno')].filter(Boolean).join(' ');
            selected.appendChild(option); selected.value = data.afiliado_id; selected.disabled = false;
            results.innerHTML = '<div class="alert alert-success mb-0">'+escapeHtml(data.message)+'</div>';
            createForm.reset();
            const createToken = createForm.querySelector('input[name="_csrf_token"]');
            if (createToken) createToken.value = csrfToken;
        } catch (error) {
            results.innerHTML = '<div class="alert alert-danger mb-0">'+escapeHtml(error.message)+'</div>';
        }
    });

    if (requestForm) requestForm.addEventListener('submit', async event => {
        event.preventDefault();
        try {
            const response = await fetch(requestForm.action, {method:'POST', body:new FormData(requestForm), headers:{'Accept':'application/json'}});
            const data = await response.json();
            if (!response.ok || !data.success) throw new Error(data.message || 'No fue posible enviar la solicitud.');
            window.alert(data.message);
            requestForm.reset();
            const requestToken = requestForm.querySelector('input[name="_csrf_token"]');
            if (requestToken) requestToken.value = csrfToken;
            selected.innerHTML = '<option value="">Primero busca o registra un jugador</option>'; selected.disabled = true;
        } catch (error) { window.alert(error.message); }
    });
});
