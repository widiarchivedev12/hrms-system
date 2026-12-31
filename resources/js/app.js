import clockCamera from './clock-camera.js';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('clockCamera', clockCamera);
});
