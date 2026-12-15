const assert=require('node:assert/strict');const v=require('../public/catalan-continuous.js');
const p=v.paragraphs('Un paràgraf breu.\n\nUn altre paràgraf breu.');assert.equal(p.length,2);assert(v.validText(p));assert(!v.validText(['a']));assert(!v.validText(['a'.repeat(401),'text']));
const sr=1000,pcm=new Float32Array(12000).fill(.1);pcm.fill(0,5000,6000);const gaps=v.pauses(pcm,sr);assert(gaps.some(t=>Math.abs(t-5.5)<.05));
assert.equal(v.suggest(p,12,gaps).cuts[1],5.5);assert.equal(v.suggest(p,12,gaps,[6]).cuts[1],6);assert(v.suggest(p,12,[]).uncertain.length===1);
assert(v.validRange(0,30,31));assert(!v.validRange(0,31,31));assert(!v.validRange(4,5,12));assert(!v.validRange(-1,5,12));assert.throws(()=>v.suggest(p,301,[]));
console.log('Continuous Catalan capture: paragraph, pause and duration contracts OK');
