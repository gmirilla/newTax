/**
 * Tailwind v3 build for the signed-in app, auth pages, superadmin and public invoice/quote pages.
 * These pages used the Tailwind CDN script, which compiles in the browser and needs script-src
 * 'unsafe-eval' plus a third-party host. This builds the same CSS ahead of time.
 * Build with: npm run build:app (also run by npm run build). Output: public/build/app.css.
 *
 * The CDN scanned the live DOM, so class names assembled at runtime (bg-{{ $color }}-100) worked.
 * A static build can't see those, hence the safelist below. Add to it if a new view builds
 * a class name from a variable.
 */
const colors = ['gray', 'slate', 'red', 'orange', 'amber', 'yellow', 'green', 'emerald', 'teal', 'blue', 'indigo', 'purple', 'pink'];
const shades = ['50', '100', '200', '300', '400', '500', '600', '700', '800', '900'];

module.exports = {
    content: [
        './resources/views/**/*.blade.php',
        './app/**/*.php',
        './public/js/tour.js',
        // Pagination links render from the framework's own view, not ours.
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
    ],
    safelist: [
        {
            pattern: new RegExp('^(bg|text|border|ring)-(' + colors.join('|') + ')-(' + shades.join('|') + ')$'),
        },
        { pattern: /^grid-cols-[1-6]$/, variants: ['md', 'lg'] },
    ],
    theme: {
        extend: {
            fontFamily: {
                display: ['Manrope', 'Inter', 'sans-serif'],
            },
        },
    },
};
