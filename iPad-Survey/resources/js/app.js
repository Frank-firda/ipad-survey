import Alpine from 'alpinejs';
import { instanceForm } from './instance-form';
import { kioskSurvey } from './kiosk-survey';

window.Alpine = Alpine;

document.addEventListener('alpine:init', () => {
    Alpine.data('instanceForm', instanceForm);
    Alpine.data('kioskSurvey', kioskSurvey);
});

Alpine.start();
