// Shrinks Bootstrap's CSS to the classes this site uses (public/vendor/bootstrap.min.css).
// The full file stays in tools/bootstrap/bootstrap.min.css. Run again after using new Bootstrap classes:
//   npm install --no-save purgecss@6 && node tools/purge-bootstrap.mjs
// then raise ASSET_V in src/helpers.php.
import { PurgeCSS } from 'purgecss';
import { writeFileSync, statSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const root = process.argv[2] || join(dirname(fileURLToPath(import.meta.url)), '..');
const [result] = await new PurgeCSS().purge({
  // glob patterns need forward slashes, also on Windows
  content: ['views/**/*.php', 'src/**/*.php', 'public/js/app.js'].map((g) => join(root, g).split('\\').join('/')),
  css: [join(root, 'tools/bootstrap/bootstrap.min.css')],
  // Classes Bootstrap's JavaScript adds while the page runs (modals, toasts, dropdowns, accordions, forms)
  safelist: {
    standard: [/^modal/, /^fade$/, /^show$/, /^showing$/, /^hide$/, /^collaps/, /^toast/, /^dropdown/, /^btn-close/,
      /^accordion/, /^was-validated$/, /^is-(valid|invalid)$/, /^(valid|invalid)-/, /^active$/, /^disabled$/, /^visually-hidden/],
    deep: [/data-bs-popper/],
    greedy: [/modal/, /dropdown/, /toast/],
  },
  keyframes: true,
  variables: false,
});
const out = join(root, 'public/vendor/bootstrap.min.css');
writeFileSync(out, '/*! Bootstrap v5.3 (MIT) | unused rules removed by tools/purge-bootstrap.mjs */' + result.css);
console.log(`bootstrap.min.css: ${statSync(join(root, 'tools/bootstrap/bootstrap.min.css')).size} -> ${statSync(out).size} bytes`);
