/**
 * Tailwind v3 build for the public pages (marketing site + storefront).
 * These pages used the Tailwind CDN script; this produces the same CSS ahead
 * of time so pages load fast. Build with: npm run build:public (also run by npm run build).
 * Output goes to public/build/, which is deployed with the other built assets.
 */
module.exports = {
    content: [
        './resources/views/marketing/**/*.blade.php',
        './resources/views/storefront/**/*.blade.php',
        './resources/views/directory/**/*.blade.php',
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/tailwind.blade.php',
        './public/js/image-tour.js',
        './public/js/marketing.js',
    ],
    theme: {
        extend: {
            colors: {
                brand: {
                    dark: '#0A1A2F',
                    gold: '#D4AF37',
                    'gold-lt': '#E8C84A',
                    'gold-dk': '#B8960F',
                    bg: '#F5F7FA',
                },
            },
            fontFamily: {
                sans: ['Inter', 'system-ui', 'sans-serif'],
                display: ['Manrope', 'Inter', 'system-ui', 'sans-serif'],
            },
            animation: { 'fade-up': 'fadeUp 0.6s ease-out forwards' },
            keyframes: {
                fadeUp: {
                    '0%': { opacity: '0', transform: 'translateY(20px)' },
                    '100%': { opacity: '1', transform: 'translateY(0)' },
                },
            },
        },
    },
};
