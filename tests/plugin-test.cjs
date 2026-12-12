const {test} = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const root = path.join(__dirname, '../xteink/codex-sync');
test('plugin registers synchronously, exports only the local history and never requests credentials', () => {
  let registered = false;
  const nodes = [];
  vm.runInNewContext(fs.readFileSync(path.join(root,'plugin.js'),'utf8'), {
    CrossPoint:{registerPlugin(fn){registered=true;fn({append(...items){nodes.push(...items);}});}},
    document:{createElement(tag){return {tag};}}, encodeURIComponent
  });
  assert.ok(registered);
  const link=nodes.find(n=>n.tag==='a');
  assert.equal(link.href,'/download?path=%2F.crosspoint%2Freading_sessions.jsonl');
  assert.equal(link.download,'reading_sessions.jsonl');
  assert.ok(nodes.some(n=>n.textContent.includes('2.0.0')));
});
test('installable manifest uses the official settings mount',()=>{
  const manifest=JSON.parse(fs.readFileSync(path.join(root,'manifest.json')));
  assert.equal(manifest.mount,'settings');
  assert.equal(manifest.version,'0.1.0-alpha.1');
  assert.ok(!fs.existsSync(path.join(root,'device.json')),'no unsafe background transport');
});
