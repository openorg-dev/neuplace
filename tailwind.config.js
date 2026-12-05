const colors = require('tailwindcss/colors')

/** @type {import('tailwindcss').Config} */
module.exports = {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
        './node_modules/flowbite/**/*.js'
    ],
    theme: {
        extend: {
            colors: {
                gray: colors.neutral,
            },
            fontFamily: {
                'slab': ['"Roboto Slab"', 'sans-serif'],
                'mono': ['"Roboto Mono"', 'serif']
            },
        },
    },
    darkMode: 'class',
    plugins: [
        require('flowbite/plugin'),
        // Add other plugins as needed
    ],
}