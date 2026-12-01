/**
 * Página para firmar el acta de entrega desde el celular (Alpine: x-data="firmaActa").
 * - Firma con el dedo en un recuadro (canvas): se envía como imagen PNG.
 * - Foto del acta firmada en papel: se achica en el celular antes de enviarla (fotos de 5-10 MB → ~1 MB).
 */
export function firmaActa(metodoInicial = 'pantalla') {
    return {
        metodo: metodoInicial,
        vacia: true,
        vistaFoto: null,
        error: '',
        enviando: false,
        ctx: null,
        dibujando: false,

        init() {
            this.$nextTick(() => this.prepararLienzo());
            window.addEventListener('resize', () => this.prepararLienzo(true));
        },

        prepararLienzo(conservar = false) {
            const lienzo = this.$refs.lienzo;
            if (!lienzo || !lienzo.offsetWidth) return;

            const anterior = conservar && !this.vacia ? lienzo.toDataURL() : null;
            const escala = Math.min(window.devicePixelRatio || 1, 2);
            lienzo.width = lienzo.offsetWidth * escala;
            lienzo.height = lienzo.offsetHeight * escala;

            this.ctx = lienzo.getContext('2d');
            this.ctx.scale(escala, escala);
            this.ctx.lineWidth = 2.4;
            this.ctx.lineCap = 'round';
            this.ctx.lineJoin = 'round';
            this.ctx.strokeStyle = '#0f172a';

            if (anterior) {
                const img = new Image();
                img.onload = () => this.ctx.drawImage(img, 0, 0, lienzo.offsetWidth, lienzo.offsetHeight);
                img.src = anterior;
            }
        },

        punto(e) {
            const r = this.$refs.lienzo.getBoundingClientRect();
            return { x: e.clientX - r.left, y: e.clientY - r.top };
        },

        empezar(e) {
            if (!this.ctx) this.prepararLienzo();
            this.dibujando = true;
            this.$refs.lienzo.setPointerCapture?.(e.pointerId);
            const p = this.punto(e);
            this.ctx.beginPath();
            this.ctx.moveTo(p.x, p.y);
            // Un toque sin mover también deja marca
            this.ctx.lineTo(p.x + 0.1, p.y + 0.1);
            this.ctx.stroke();
        },

        mover(e) {
            if (!this.dibujando) return;
            const p = this.punto(e);
            this.ctx.lineTo(p.x, p.y);
            this.ctx.stroke();
            this.vacia = false;
            this.error = '';
        },

        terminar() {
            this.dibujando = false;
        },

        limpiar() {
            const l = this.$refs.lienzo;
            this.ctx?.clearRect(0, 0, l.width, l.height);
            this.vacia = true;
        },

        /** Achica la foto (máx. 1800 px) y la deja en el mismo campo del formulario. */
        async alElegirFoto(e) {
            const entrada = e.target;
            const archivo = entrada.files?.[0];
            this.error = '';
            if (!archivo) { this.vistaFoto = null; return; }

            try {
                const imagen = await createImageBitmap(archivo);
                const factor = Math.min(1, 1800 / Math.max(imagen.width, imagen.height));
                const lienzo = document.createElement('canvas');
                lienzo.width = Math.round(imagen.width * factor);
                lienzo.height = Math.round(imagen.height * factor);
                const c = lienzo.getContext('2d');
                // Fondo blanco: un PNG transparente pasado a JPG quedaría con fondo negro
                c.fillStyle = '#fff';
                c.fillRect(0, 0, lienzo.width, lienzo.height);
                c.drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
                const blob = await new Promise((ok) => lienzo.toBlob(ok, 'image/jpeg', 0.85));

                if (blob && blob.size < archivo.size) {
                    const dt = new DataTransfer();
                    dt.items.add(new File([blob], 'acta-firmada.jpg', { type: 'image/jpeg' }));
                    entrada.files = dt.files;
                }
            } catch {
                // Si el navegador no puede achicarla, se envía la foto original
            }

            this.vistaFoto = URL.createObjectURL(entrada.files[0]);
        },

        enviar(e) {
            if (this.metodo === 'pantalla') {
                if (this.vacia) {
                    e.preventDefault();
                    this.error = 'Firme en el recuadro antes de enviar.';
                    return;
                }
                this.$refs.firma.value = this.$refs.lienzo.toDataURL('image/png');
            } else if (!this.$refs.foto.files?.length) {
                e.preventDefault();
                this.error = 'Saque la foto del acta firmada.';
                return;
            }
            this.enviando = true;
        },
    };
}
