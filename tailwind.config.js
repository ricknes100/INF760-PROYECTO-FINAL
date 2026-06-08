import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import colors from 'tailwindcss/colors';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    theme: {
        colors: {
            white: '#FFFFFF',
            black: '#000000',
            primary: '#0564FF',
            secondary: '#FED18C',
            light: '#E5EAEF',
            dark: '#2A3447',
            success: '#49A078',
            danger: '#f43F5E',
            gray: colors.gray,
            slate: colors.slate
        },
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
        },
    },

    plugins: [forms],
};
