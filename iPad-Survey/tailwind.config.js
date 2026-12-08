import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Work Sans"', ...defaultTheme.fontFamily.sans],
                serif: ['"Libertinus Serif"', ...defaultTheme.fontFamily.serif],
                mono: ['"IBM Plex Mono"', ...defaultTheme.fontFamily.mono],
            },
            colors: {
                firda: {
                    ink: '#3c3c3c',
                    muted: '#4f6261',
                    sidebar: '#3a5757',
                    active: '#293e3e',
                    gold: '#ffcd00',
                    lime: '#dee8e1',
                    line: '#bccec2',
                    stroke: '#6d8582',
                    sage: '#bccec2',
                    mist: '#f2f5f3',
                    primary: '#3a5757',
                    nav: '#edf4ef',
                    alert: '#fff2bf',
                    danger: '#a12c28',
                    sky: '#dff0f9',
                },
            },
        },
    },

    plugins: [forms],
};
