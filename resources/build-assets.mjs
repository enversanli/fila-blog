// Copies the libraries and fonts that the site needs from node_modules to public/assets
import { copyFileSync, mkdirSync } from 'node:fs';

const from = 'node_modules/';
const to = 'public/assets/';
mkdirSync(to + 'fonts', { recursive: true });

copyFileSync(from + 'swiper/swiper-bundle.min.css', to + 'swiper.css');
copyFileSync(from + 'swiper/swiper-bundle.min.js', to + 'swiper.js');
copyFileSync(from + 'alpinejs/dist/cdn.min.js', to + 'alpine.js');

for (const weight of [300, 400, 500, 600, 700, 800, 900]) {
    for (const subset of ['latin', 'latin-ext']) {
        const file = `poppins-${subset}-${weight}-normal.woff2`;
        copyFileSync(`${from}@fontsource/poppins/files/${file}`, `${to}fonts/${file}`);
    }
}
