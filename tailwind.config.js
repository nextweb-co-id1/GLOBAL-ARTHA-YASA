import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
// Container queries (@container, @[40rem]:...) untuk komponen yang responsif terhadap lebar wadahnya,
// mis. pagination global (resources/views/vendor/pagination/app.blade.php). Bawaan di Tailwind v4.
import containerQueries from '@tailwindcss/container-queries';

/** @type {import('tailwindcss').Config} */
export default {
    // Dark mode dikontrol lewat class "dark" di <html> (lihat resources/js/theme.js).
    darkMode: 'class',

    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        // Kelas Tailwind di HTML yang dibangun JS (mis. popup peta).
        './resources/js/**/*.js',
        // Kelas warna status yang didefinisikan di enum (textClass()).
        './app/Enums/**/*.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms, containerQueries],
};
