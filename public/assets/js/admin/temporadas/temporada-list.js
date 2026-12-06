document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-bs-toggle="popover"]').forEach(function (element) {
        new bootstrap.Popover(element);
    });
});

(function () {
    'use strict';

    const acciones = {
        'btn-cerrar': {
            title: '¿Cerrar definitivamente la temporada?',
            text: 'La temporada quedará archivada y ya no permitirá modificaciones.',
            confirm: 'Sí, cerrar'
        },
        'btn-activar': {
            title: '¿Activar temporada?',
            text: 'La temporada activa actual pasará automáticamente a estado Finalizada.',
            confirm: 'Sí, activar'
        },
        'btn-delete': {
            title: '¿Eliminar temporada?',
            text: 'Solo se pueden eliminar temporadas en borrador. Confirma que deseas continuar.',
            confirm: 'Sí, eliminar'
        },
        'btn-finalizar': {
            title: '¿Finalizar temporada?',
            text: 'La temporada dejará de aceptar nuevos torneos y afiliaciones, pero conservará sus procesos históricos.',
            confirm: 'Sí, finalizar'
        }
    };

    document.addEventListener('click', function (event) {
        const button = event.target.closest('.btn-cerrar, .btn-activar, .btn-delete, .btn-finalizar');
        if (!button) return;

        event.preventDefault();

        const url = new URL(button.getAttribute('href'), window.location.href);
        const action = url.searchParams.get('action');
        const id = url.searchParams.get('id');
        const config = Object.entries(acciones).find(([className]) => button.classList.contains(className))?.[1];

        if (!id || !action || !config) {
            Swal.fire('Error', 'No fue posible identificar la acción o temporada.', 'error');
            return;
        }

        const submit = function () {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            if (!token) {
                Swal.fire('Error', 'No se encontró el token de seguridad. Actualiza la página.', 'error');
                return;
            }

            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'index.php?page=temporadas&action=' + encodeURIComponent(action);

            [['id', id], ['_csrf_token', token]].forEach(function ([name, value]) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            });

            document.body.appendChild(form);
            form.submit();
        };

        if (typeof Swal === 'undefined') {
            if (window.confirm(config.title + '\\n' + config.text)) submit();
            return;
        }

        Swal.fire({
            icon: 'warning',
            title: config.title,
            text: config.text,
            showCancelButton: true,
            confirmButtonText: config.confirm,
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#0033ff'
        }).then(function (result) {
            if (result.isConfirmed) submit();
        });
    });
})();
