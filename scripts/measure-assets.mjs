import { readFileSync } from 'node:fs';
import { gzipSync } from 'node:zlib';
const manifest = JSON.parse(readFileSync('public/build/manifest.json', 'utf8'));
function files(key, seen = new Set()) {
  if (seen.has(key)) return [];
  seen.add(key);
  const entry = manifest[key];
  if (!entry) throw new Error(`Missing build entry: ${key}`);
  return [entry.file, ...(entry.css ?? []), ...(entry.imports ?? []).flatMap((value) => files(value, seen))];
}
for (const page of ['Marketing', 'TeacherPublic', 'PublicLogin', 'TeacherManagement', 'WorkspaceManagement', 'StudentDashboard', 'AssessmentAttempt']) {
  const assets = [...new Set([...files('resources/js/app.ts'), ...files(`resources/js/pages/${page}.vue`)])];
  const bytes = { js: 0, css: 0 };
  for (const path of assets) {
    const type = path.endsWith('.js') ? 'js' : path.endsWith('.css') ? 'css' : null;
    if (type) bytes[type] += gzipSync(readFileSync(`public/build/${path}`)).length;
  }
  console.log(JSON.stringify({ page, gzipBytes: bytes, note: 'Cold route static imports; lazy QR/camera chunks and fonts excluded.' }));
}
