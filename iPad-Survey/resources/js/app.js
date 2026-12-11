import Alpine from 'alpinejs';
import { kioskSurvey } from './kiosk-survey';

window.Alpine = Alpine;

document.addEventListener('alpine:init', () => {
    Alpine.data('kioskSurvey', kioskSurvey);
});

Alpine.start();
