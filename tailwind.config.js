import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.tsx',
    ],

    theme: {
        extend: {
            colors: {
                primary: '#0b178a',
                secondary: '#64748b',
                danger: '#e11d48',
                success: '#059669',
            },
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            // Escala base de Tailwind desplazada +2px (16px -> 18px).
            // El interlineado también sube 2px para conservar el aire entre líneas.
            fontSize: {
                xs: ['0.875rem', { lineHeight: '1.125rem' }], // 14px / 18px
                sm: ['1rem', { lineHeight: '1.375rem' }], // 16px / 22px
                base: ['1.125rem', { lineHeight: '1.625rem' }], // 18px / 26px
                lg: ['1.25rem', { lineHeight: '1.875rem' }], // 20px / 30px
                xl: ['1.375rem', { lineHeight: '1.875rem' }], // 22px / 30px
                '2xl': ['1.625rem', { lineHeight: '2.125rem' }], // 26px / 34px
                '3xl': ['2rem', { lineHeight: '2.375rem' }], // 32px / 38px
                '4xl': ['2.375rem', { lineHeight: '2.625rem' }], // 38px / 42px
                '5xl': ['3.125rem', { lineHeight: '3.125rem' }], // 50px / 50px
            },
            keyframes: {
                'fade-in': {
                    from: { opacity: '0' },
                    to: { opacity: '1' },
                },
                'slide-up': {
                    from: {
                        opacity: '0',
                        transform: 'translateY(20px) scale(0.95)',
                    },
                    to: {
                        opacity: '1',
                        transform: 'translateY(0) scale(1)',
                    },
                },
            },
            animation: {
                'fade-in': 'fade-in 0.2s ease-out',
                'slide-up': 'slide-up 0.3s cubic-bezier(0.16, 1, 0.3, 1)',
            },
        },
    },

    plugins: [forms],
};
