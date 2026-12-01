import defaultTheme from 'tailwindcss/defaultTheme';
import colors from 'tailwindcss/colors';
import forms from '@tailwindcss/forms';

/**
 * Tema visual de Bodega TI: grises fríos y suaves (slate), un azul de marca suave en lugar del
 * índigo de Breeze, bordes más redondeados y sombras tenues con un borde fino.
 * Al cambiar los colores aquí, todas las vistas toman el nuevo estilo sin tocar cada archivo.
 */

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                gray: colors.slate,
                // Azul de marca (reemplaza al índigo usado en enlaces, botones y foco)
                indigo: {
                    50: '#f2f6fe',
                    100: '#e3ebfc',
                    200: '#cddcfa',
                    300: '#a9c2f5',
                    400: '#7fa0ee',
                    500: '#5b80e6',
                    600: '#4564d9',
                    700: '#3a52c2',
                    800: '#33459c',
                    900: '#2e3d7a',
                    950: '#1f274b',
                },
                green: colors.emerald,
                yellow: colors.amber,
            },
            borderRadius: {
                md: '0.625rem',
                lg: '0.875rem',
                xl: '1.125rem',
                '2xl': '1.5rem',
            },
            boxShadow: {
                xs: '0 1px 2px 0 rgb(15 23 42 / 0.04)',
                // Tarjetas: borde fino + sombra difusa
                sm: '0 0 0 1px rgb(15 23 42 / 0.06), 0 1px 2px 0 rgb(15 23 42 / 0.04), 0 6px 16px -6px rgb(15 23 42 / 0.06)',
                DEFAULT: '0 0 0 1px rgb(15 23 42 / 0.06), 0 2px 4px 0 rgb(15 23 42 / 0.04), 0 8px 20px -8px rgb(15 23 42 / 0.08)',
                md: '0 0 0 1px rgb(15 23 42 / 0.06), 0 4px 8px -2px rgb(15 23 42 / 0.06), 0 12px 28px -10px rgb(15 23 42 / 0.12)',
                lg: '0 0 0 1px rgb(15 23 42 / 0.05), 0 10px 30px -8px rgb(15 23 42 / 0.16)',
            },
        },
    },

    plugins: [forms],
};
