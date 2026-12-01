import Swal from 'sweetalert2';

/**
 * Confirmaciones con SweetAlert2 en lugar del confirm() del navegador.
 *
 * Uso en las vistas: poner en el formulario o en su botón de envío
 *   data-confirmar="¿Texto de la pregunta?"
 * y opcionalmente:
 *   data-confirmar-detalle="Texto más pequeño bajo la pregunta"
 *   data-confirmar-boton="Sí, eliminar"
 *   data-confirmar-tipo="peligro"   (botón rojo e ícono de advertencia)
 *
 * Se intercepta el envío del formulario (después de la validación del navegador),
 * se muestra la ventana y, si acepta, se vuelve a enviar con el mismo botón.
 */
const botonBase = 'inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-semibold transition focus:outline-none focus:ring-4';

function preguntar({ titulo, detalle, boton, peligro }) {
    return Swal.fire({
        title: titulo,
        text: detalle || undefined,
        icon: peligro ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonText: boton || 'Sí, continuar',
        cancelButtonText: 'No, volver',
        reverseButtons: true,
        focusCancel: peligro,
        buttonsStyling: false,
        customClass: {
            popup: 'rounded-2xl',
            title: 'text-lg font-semibold text-gray-800',
            htmlContainer: 'text-sm text-gray-600',
            actions: 'gap-3',
            confirmButton: peligro
                ? `${botonBase} bg-red-500 text-white hover:bg-red-600 focus:ring-red-200`
                : `${botonBase} bg-indigo-600 text-white hover:bg-indigo-500 focus:ring-indigo-200`,
            cancelButton: `${botonBase} border border-gray-200 bg-white text-gray-700 hover:bg-gray-50 focus:ring-indigo-100`,
        },
    }).then((r) => r.isConfirmed);
}

export function iniciarConfirmaciones() {
    document.addEventListener('submit', (e) => {
        const form = e.target;
        const boton = e.submitter;
        const origen = boton?.dataset.confirmar ? boton : form;

        if (!origen.dataset?.confirmar || form.dataset.confirmado === '1') {
            delete form.dataset.confirmado;
            return;
        }

        e.preventDefault();

        preguntar({
            titulo: origen.dataset.confirmar,
            detalle: origen.dataset.confirmarDetalle,
            boton: origen.dataset.confirmarBoton,
            peligro: origen.dataset.confirmarTipo === 'peligro',
        }).then((ok) => {
            if (!ok) return;
            form.dataset.confirmado = '1';
            form.requestSubmit(boton || undefined);
        });
    });
}
