/*
 * QR-Code per Kamera lesen (Helferkarten, Backstage-Ausweise).
 * Nutzt den eingebauten BarcodeDetector, sonst jsQR (erst bei Bedarf
 * geladen). Die Kamera geht nur über HTTPS bzw. localhost; ohne
 * Kamera bleibt der Hand-Scanner bzw. das Eintippen.
 *
 * Alpine: x-data="qrScanner($wire, 'findHelper')"
 */
const scanner = (wire, method) => ({
    active: false,
    error: null,
    stream: null,
    frame: null,

    get supported() {
        return !! navigator.mediaDevices?.getUserMedia && window.isSecureContext;
    },

    async start() {
        this.error = null;

        if (! this.supported) {
            this.error = 'Kamera nur über HTTPS verfügbar – Code bitte scannen oder eintippen.';

            return;
        }

        try {
            this.stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment' },
                audio: false,
            });
        } catch {
            this.error = 'Kein Zugriff auf die Kamera.';

            return;
        }

        this.active = true;
        await this.$nextTick();

        const video = this.$refs.video;
        video.srcObject = this.stream;
        video.setAttribute('playsinline', 'true');
        await video.play().catch(() => {});

        const detect = await this.detector();
        const canvas = document.createElement('canvas');
        const context = canvas.getContext('2d', { willReadFrequently: true });

        const tick = async () => {
            if (! this.active) {
                return;
            }

            if (video.readyState >= 2 && video.videoWidth > 0) {
                const code = await detect(video, canvas, context).catch(() => null);

                if (code) {
                    navigator.vibrate?.(80);
                    this.stop();
                    wire.call(method, code);

                    return;
                }
            }

            this.frame = requestAnimationFrame(tick);
        };

        tick();
    },

    async detector() {
        if ('BarcodeDetector' in window) {
            try {
                const native = new window.BarcodeDetector({ formats: ['qr_code'] });

                return async (video) => (await native.detect(video))[0]?.rawValue ?? null;
            } catch {
                // fällt auf jsQR zurück
            }
        }

        const { default: jsQR } = await import('jsqr');

        return async (video, canvas, context) => {
            const width = Math.min(640, video.videoWidth);
            const height = Math.round(video.videoHeight * (width / video.videoWidth));

            canvas.width = width;
            canvas.height = height;
            context.drawImage(video, 0, 0, width, height);

            const image = context.getImageData(0, 0, width, height);

            return jsQR(image.data, width, height, { inversionAttempts: 'dontInvert' })?.data ?? null;
        };
    },

    stop() {
        this.active = false;
        cancelAnimationFrame(this.frame);
        this.stream?.getTracks().forEach((track) => track.stop());
        this.stream = null;
    },

    destroy() {
        this.stop();
    },
});

if (window.Alpine) {
    window.Alpine.data('qrScanner', scanner);
} else {
    document.addEventListener('alpine:init', () => window.Alpine.data('qrScanner', scanner));
}
