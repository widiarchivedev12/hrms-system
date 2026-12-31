/**
 * Clock button flow on the employee home page:
 * location first, then the front camera, one photo, upload through Livewire, then clock.
 *
 * There is deliberately no gallery option: the only way to get a selfie is the live camera.
 * The time is never sent; the server uses its own clock.
 */

const MAX_PHOTO_WIDTH = 720;
const JPEG_QUALITY = 0.85;
const LOCATION_TIMEOUT_MS = 15000;

const problems = {
    insecure: {
        title: 'Kamera dan lokasi tidak bisa dipakai di alamat ini',
        body: 'Buka aplikasi lewat alamat https:// lalu coba lagi.',
    },
    cameraDenied: {
        title: 'Izin kamera ditolak',
        body: 'Buka pengaturan situs di browser (ikon gembok di samping alamat), izinkan Kamera, lalu muat ulang halaman.',
    },
    cameraUnavailable: {
        title: 'Kamera tidak bisa dibuka',
        body: 'Pastikan kamera tidak sedang dipakai aplikasi lain, lalu coba lagi. Jika tetap gagal, minta HR mencatat absensi Anda.',
    },
    locationDenied: {
        title: 'Izin lokasi ditolak',
        body: 'Buka pengaturan situs di browser (ikon gembok di samping alamat), izinkan Lokasi, lalu muat ulang halaman.',
    },
    locationNotFound: {
        title: 'Lokasi tidak ditemukan',
        body: 'Nyalakan GPS/lokasi di ponsel, pindah ke tempat terbuka atau dekat jendela, lalu coba lagi.',
    },
    uploadFailed: {
        title: 'Foto gagal dikirim',
        body: 'Periksa koneksi internet Anda, lalu coba lagi.',
    },
};

function currentPosition() {
    return new Promise((resolve, reject) => {
        if (!('geolocation' in navigator)) {
            reject({ code: 2 });

            return;
        }

        navigator.geolocation.getCurrentPosition(resolve, reject, {
            enableHighAccuracy: true,
            timeout: LOCATION_TIMEOUT_MS,
            maximumAge: 0,
        });
    });
}

export default function clockCamera() {
    return {
        /** 'idle' | 'locating' | 'camera' | 'sending' */
        step: 'idle',
        busy: false,
        problem: null,
        problems,
        stream: null,
        time: '',
        timer: null,

        get busyLabel() {
            return {
                locating: 'Mencari lokasi...',
                sending: 'Mengirim...',
            }[this.step] ?? 'Memproses...';
        },

        init() {
            this.tick();
            this.timer = setInterval(() => this.tick(), 1000);
        },

        destroy() {
            clearInterval(this.timer);
            this.stopCamera();
        },

        tick() {
            this.time = new Date().toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
                timeZone: 'Asia/Jakarta',
            });
        },

        async start() {
            if (this.busy) {
                return;
            }

            this.problem = null;

            if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
                this.problem = 'insecure';

                return;
            }

            this.busy = true;
            this.step = 'locating';

            try {
                const position = await currentPosition();
                this.$wire.$set('latitude', position.coords.latitude, false);
                this.$wire.$set('longitude', position.coords.longitude, false);
            } catch (error) {
                this.problem = error?.code === 1 ? 'locationDenied' : 'locationNotFound';
                this.reset();

                return;
            }

            try {
                this.stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: 'user' },
                    audio: false,
                });
            } catch (error) {
                this.problem = ['NotAllowedError', 'SecurityError'].includes(error?.name)
                    ? 'cameraDenied'
                    : 'cameraUnavailable';
                this.reset();

                return;
            }

            this.$refs.video.srcObject = this.stream;
            this.step = 'camera';
            this.busy = false;
        },

        async capture() {
            const video = this.$refs.video;

            if (this.busy || !video.videoWidth) {
                return;
            }

            this.busy = true;

            const width = Math.min(MAX_PHOTO_WIDTH, video.videoWidth);
            const height = Math.round(video.videoHeight * (width / video.videoWidth));
            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            canvas.getContext('2d').drawImage(video, 0, 0, width, height);

            this.stopCamera();
            this.step = 'sending';

            const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', JPEG_QUALITY));

            if (!blob) {
                this.problem = 'cameraUnavailable';
                this.reset();

                return;
            }

            try {
                await this.$wire.$upload('selfie', new File([blob], 'selfie.jpg', { type: 'image/jpeg' }));
                await this.$wire.clock();
            } catch {
                this.problem = 'uploadFailed';
            }

            this.reset();
        },

        cancel() {
            this.stopCamera();
            this.reset();
        },

        reset() {
            this.step = 'idle';
            this.busy = false;
        },

        stopCamera() {
            this.stream?.getTracks().forEach((track) => track.stop());
            this.stream = null;

            if (this.$refs.video) {
                this.$refs.video.srcObject = null;
            }
        },
    };
}
