// Generates random JSON cases + expected TOON from the official reference encoder.
// Usage: node toon_fuzz_gen.mjs <path-to-toon-package-dir> <out.json> [count]
import { pathToFileURL } from 'node:url';
import fs from 'node:fs';
import path from 'node:path';
const pkg = process.argv[2], out = process.argv[3], count = +(process.argv[4] || 3000);
const { encode } = await import(pathToFileURL(path.join(pkg, 'dist/index.mjs')).href);
let seed = 12345;
const rnd = () => (seed = (seed * 1664525 + 1013904223) >>> 0) / 2 ** 32;
const pick = a => a[Math.floor(rnd() * a.length)];
const strs = ['', ' ', 'a', 'hello world', 'x,y', 'a:b', '-', '-x', '#tag', 'true', 'false', 'null', '42', '05', '1e5', '-3.5', '"q"', 'back\\slash', 'line\nbreak', 'tab\there', ' lead', 'trail ', '[x]', '{y}', 'ünï', '日本語', '😀', 'https://example.com/a?b=c,d', 'a|b', '\u0001ctl', '\r'];
const keyPool = ['id', 'name', 'url', 'a b', 'x.y', '_k', 'k-1', 'ü', '', 'a:b', 'status', 'level', 'my key', 'K9', '1a', '-z'];
function num() {
  return pick([0, 1, -1, 42, 3.14, -0.5, 1e21, 1.5e-7, 123456789012, 0.1, 1e-6, 1e20, 2.5e25, 100, 1234.5678, -1e-10, 999999999999999900000]);
}
function prim() { const r = rnd(); if (r < .3) return pick(strs); if (r < .6) return num(); if (r < .8) return rnd() < .5; return null; }
function obj(d) { const o = {}; const n = 1 + Math.floor(rnd() * 4); for (let i = 0; i < n; i++) o[pick(keyPool)] = val(d + 1); return o; }
function uniformRows(d) {
  const keys = []; const n = 1 + Math.floor(rnd() * 3); while (keys.length < n) { const k = pick(keyPool); if (!keys.includes(k)) keys.push(k); }
  const nested = rnd() < .3 ? pick(keys) : null;
  const rows = []; const m = 1 + Math.floor(rnd() * 4);
  for (let i = 0; i < m; i++) { const o = {}; for (const k of keys) o[k] = k === nested ? { id: i, v: prim() } : prim(); rows.push(o); }
  return rows;
}
function arr(d) {
  const r = rnd();
  if (r < .1) return [];
  if (r < .35) return Array.from({ length: 1 + Math.floor(rnd() * 4) }, prim);
  if (r < .6) return uniformRows(d);
  if (r < .7) return Array.from({ length: 1 + Math.floor(rnd() * 3) }, () => Array.from({ length: Math.floor(rnd() * 3) }, prim));
  return Array.from({ length: 1 + Math.floor(rnd() * 3) }, () => val(d + 1));
}
function val(d) { if (d > 3) return prim(); const r = rnd(); if (r < .3) return prim(); if (r < .6) return obj(d); return arr(d); }
const cases = [];
for (let i = 0; i < count; i++) {
  let v = rnd() < .8 ? obj(0) : arr(0);
  // avoid purely-numeric key edge cases and empty-object ambiguity (none generated)
  const json = JSON.stringify(v);
  cases.push({ json, toon: encode(JSON.parse(json)) });
}
fs.writeFileSync(out, JSON.stringify(cases));
console.log('generated', cases.length);
