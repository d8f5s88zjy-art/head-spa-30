// Brána: každý skript správy v sprava/assets sa dá prečítať ako ECMAScript 5 (bez =>, const, let, šablónových reťazcov…).
// Počítač v predajni má starý prehliadač; skript, ktorý by nevedel prečítať, by nespustil celý a správa by ostala bez
// pohodlia (počítadlá, zmenšenie fotky). Pravidlo samo nestačí, preto ho stráži rozbor programom acorn.
//   node --expose-internals sprava/testy/es5.cjs <priečinok so skriptami> [ďalší…]     (spúšťa ho sprava/testy/e2e.sh)
// acorn sa berie z /opt/node-tools, z node_modules, alebo ten, ktorý má v sebe node (preto --expose-internals).
const fs = require('fs'), path = require('path');
let acorn = null;
for (const m of ['/opt/node-tools/node_modules/acorn', 'acorn', 'internal/deps/acorn/acorn/dist/acorn']) { try { acorn = require(m); break; } catch (e) { /* ďalší */ } }
if (!acorn) { console.error('es5: chýba acorn (node --expose-internals sprava/testy/es5.cjs …)'); process.exit(2); }
const dirs = process.argv.slice(2);
if (!dirs.length) { console.error('Zadajte priečinok so skriptami.'); process.exit(2); }
let n = 0, zle = 0;
for (const d of dirs) for (const f of fs.readdirSync(d).filter((x) => x.endsWith('.js')).sort()) {
  n++;
  try { acorn.parse(fs.readFileSync(path.join(d, f), 'utf8'), { ecmaVersion: 5, sourceType: 'script' }); }
  catch (e) { zle++; console.error(`es5: ${path.join(d, f)}: ${e.message}`); }
}
console.log(`skripty správy ako ECMAScript 5: ${n} súborov, chybných ${zle}`);
process.exit(zle || !n ? 1 : 0);
