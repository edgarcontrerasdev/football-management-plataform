/**
 * Protección CSRF global para el panel administrativo.
 *
 * Inserta el token en formularios POST y lo adjunta a las solicitudes
 * fetch de escritura. La validación definitiva se realiza en Router.php.
 */
(() => {
    'use strict';

    const meta = document.querySelector('meta[name="csrf-token"]');
    const token = meta?.getAttribute('content') || '';

    if (!token) {
        console.error('AFEC: no fue posible obtener el token CSRF.');
        return;
    }

    const addTokenToForm = form => {
        if (!(form instanceof HTMLFormElement)) return;

        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method !== 'POST') return;

        let field = form.querySelector('input[name="_csrf_token"]');
        if (!field) {
            field = document.createElement('input');
            field.type = 'hidden';
            field.name = '_csrf_token';
            form.appendChild(field);
        }
        field.value = token;
    };

    const scanForms = root => {
        if (root instanceof HTMLFormElement) addTokenToForm(root);
        if (root.querySelectorAll) {
            root.querySelectorAll('form').forEach(addTokenToForm);
        }
    };

    const initialize = () => {
        scanForms(document);

        // También cubre formularios creados dinámicamente por modales o scripts.
        const observer = new MutationObserver(records => {
            records.forEach(record => {
                record.addedNodes.forEach(node => {
                    if (node.nodeType === Node.ELEMENT_NODE) scanForms(node);
                });
            });
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialize, { once: true });
    } else {
        initialize();
    }

    // Adjunta el token a las peticiones fetch sin alterar las consultas GET.
    const originalFetch = window.fetch.bind(window);
    window.fetch = (resource, options = {}) => {
        const method = String(options.method || resource?.method || 'GET').toUpperCase();
        if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) {
            return originalFetch(resource, options);
        }

        const headers = new Headers(resource instanceof Request ? resource.headers : undefined);
        new Headers(options.headers || {}).forEach((value, name) => headers.set(name, value));
        headers.set('X-CSRF-TOKEN', token);
        headers.set('X-Requested-With', 'XMLHttpRequest');

        const init = { ...options, method, headers };
        if (options.body !== undefined) {
            const body = options.body;
            if (body instanceof FormData || body instanceof URLSearchParams) {
                body.set('_csrf_token', token);
            }
            init.body = body;
        }

        return originalFetch(resource, init);
    };

    // Compatibilidad con peticiones jQuery AJAX existentes.
    if (window.jQuery && typeof window.jQuery.ajaxPrefilter === 'function') {
        window.jQuery.ajaxPrefilter((options, originalOptions, jqXHR) => {
            const method = String(options.type || options.method || 'GET').toUpperCase();
            if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) return;

            jqXHR.setRequestHeader('X-CSRF-TOKEN', token);
            jqXHR.setRequestHeader('X-Requested-With', 'XMLHttpRequest');

            if (options.data instanceof FormData || options.data instanceof URLSearchParams) {
                options.data.set('_csrf_token', token);
            } else if (options.data && typeof options.data === 'object') {
                options.data._csrf_token = token;
            }
        });
    }
})();
