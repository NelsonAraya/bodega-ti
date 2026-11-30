/**
 * Lista desplegable con buscador (componente <x-buscador-select>).
 * Busca sin distinguir mayúsculas ni tildes, por todas las palabras escritas ("salud cesfam"),
 * en el texto, el detalle y las palabras clave de cada opción. Se maneja con el teclado
 * (↑ ↓ para moverse, Enter para elegir, Esc para cerrar).
 *
 * Opciones: [{ id, texto, detalle?, claves? }]. El valor elegido queda en `valor`, que se conecta
 * con el formulario mediante x-modelable / x-model.
 */
const normalizar = (t) => String(t ?? '')
    .normalize('NFD').replace(/[̀-ͯ]/g, '')
    .toLowerCase().replace(/\s+/g, ' ').trim();

export function buscadorSelect(opciones, valorInicial = '') {
    const lista = opciones.map((o) => ({
        ...o,
        id: String(o.id),
        _buscar: normalizar([o.texto, o.detalle, o.claves].filter(Boolean).join(' ')),
    }));

    return {
        opciones: lista,
        valor: String(valorInicial ?? ''),
        q: '',
        abierto: false,
        activo: 0,

        get seleccionada() {
            return this.opciones.find((o) => o.id === String(this.valor)) ?? null;
        },

        get filtradas() {
            const partes = normalizar(this.q).split(' ').filter(Boolean);
            if (!partes.length) return this.opciones;
            return this.opciones.filter((o) => partes.every((p) => o._buscar.includes(p)));
        },

        abrir() {
            if (this.abierto) return;
            this.abierto = true;
            this.q = '';
            const i = this.filtradas.findIndex((o) => o.id === String(this.valor));
            this.activo = i >= 0 ? i : 0;
            this.$nextTick(() => { this.$refs.buscar?.focus(); this.verActivo(); });
        },

        cerrar() {
            this.abierto = false;
            this.q = '';
        },

        elegir(opcion) {
            this.valor = opcion ? opcion.id : '';
            this.cerrar();
            this.$refs.boton?.focus();
            // Aviso al formulario (después de que x-model copie el valor)
            this.$nextTick(() => this.$dispatch('elegido', { valor: this.valor }));
        },

        mover(paso) {
            if (!this.abierto) { this.abrir(); return; }
            const total = this.filtradas.length;
            if (!total) return;
            this.activo = (this.activo + paso + total) % total;
            this.verActivo();
        },

        confirmar() {
            const opcion = this.filtradas[this.activo];
            if (opcion) this.elegir(opcion);
        },

        verActivo() {
            this.$nextTick(() => this.$refs.lista?.querySelector(`[data-indice="${this.activo}"]`)?.scrollIntoView({ block: 'nearest' }));
        },

        /** Resalta en negrita lo buscado dentro del texto (sin tildes ni mayúsculas). */
        resaltar(texto) {
            const escapar = (s) => s.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
            const partes = normalizar(this.q).split(' ').filter(Boolean);
            if (!partes.length) return escapar(texto);
            const base = normalizar(texto);
            // La normalización conserva la longitud de cada letra salvo espacios repetidos; los textos ya vienen limpios
            const marcas = new Array(texto.length).fill(false);
            for (const p of partes) {
                let i = base.indexOf(p);
                while (i !== -1) { for (let k = i; k < i + p.length; k++) marcas[k] = true; i = base.indexOf(p, i + p.length); }
            }
            let html = '';
            for (let k = 0; k < texto.length; k++) {
                const c = escapar(texto[k]);
                const abre = marcas[k] && !marcas[k - 1];
                const cierra = marcas[k] && !marcas[k + 1];
                html += (abre ? '<mark class="rounded bg-indigo-100 px-0.5 text-indigo-800">' : '') + c + (cierra ? '</mark>' : '');
            }
            return html;
        },
    };
}
