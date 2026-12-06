import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { fileURLToPath, URL } from 'node:url';
import { readFileSync } from 'node:fs';
import { defineConfig } from 'vite';

export default defineConfig({
  plugins: [
    laravel({ input: ['resources/js/app.ts'], refresh: true }),
    tailwindcss(),
    vue(),
    {
      name: 'font-license-notices',
      generateBundle() {
        this.emitFile({
          type: 'asset',
          fileName: 'licenses/phone-country-metadata-Apache-2.0.txt',
          source: readFileSync('licenses/phone-country-metadata-Apache-2.0.txt', 'utf8'),
        });
        this.emitFile({
          type: 'asset',
          fileName: 'licenses/source-notices.txt',
          source: readFileSync('THIRD_PARTY_NOTICES.md', 'utf8'),
        });
        for (const font of ['cairo', 'inter']) {
          this.emitFile({
            type: 'asset',
            fileName: `licenses/${font}-OFL.txt`,
            source: readFileSync(`node_modules/@fontsource-variable/${font}/LICENSE`, 'utf8'),
          });
        }
        for (const [name, path] of [
          ['qrcode-generator', 'licenses/qrcode-generator-MIT.txt'],
          ['qr-scanner', 'node_modules/qr-scanner/LICENSE'],
        ]) {
          this.emitFile({
            type: 'asset',
            fileName: `licenses/${name}-MIT.txt`,
            source: readFileSync(path!, 'utf8'),
          });
        }
      },
    },
  ],
  resolve: { alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) } },
});
