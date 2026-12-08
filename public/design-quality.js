/* Local, deterministic preflight. No remote calls or invented quality scores. */
(function(root){
'use strict';
function luminance(hex){const a=hex.match(/^#([0-9a-f]{6})$/i);if(!a)return null;return [0,2,4].map(i=>parseInt(a[1].slice(i,i+2),16)/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4).reduce((s,v,i)=>s+v*[.2126,.7152,.0722][i],0);}
function contrast(a,b){const x=luminance(a),y=luminance(b);return x===null||y===null?null:(Math.max(x,y)+.05)/(Math.min(x,y)+.05);}
function inspect(doc,dims,measure){const issues=[];const [w,h]=dims;doc.pages.forEach((p,i)=>{const add=(message)=>issues.push(`Página ${i+1}: ${message}`);const visible=p.layers.filter(l=>!l.hidden&&l.opacity!==0);if(!visible.length)add('Página vacía');visible.forEach((l,j)=>{if(l.type!=='text')return;const name=l.name||`texto ${j+1}`;if(!l.text.trim())return;if(l.rotation===0&&(l.x<0||l.y<0||l.x+l.w>w||l.y+l.h>h))add(`${name}: fuera del lienzo`);if(doc.format==='story'&&(l.y<h*.12||l.y+l.h>h*.82))add(`${name}: revisar zona segura de interfaz`);const m=measure(l);if(m.height>l.h||m.width>l.w)add(`${name}: texto desbordado`);if(l.size<24)add(`${name}: tamaño pequeño para móvil`);if(l.bg||(!p.background2&&visible.every(v=>v.type==='text'))){const r=contrast(l.color,l.bg||p.background);if(r!==null&&r<4.5)add(`${name}: contraste bajo (${r.toFixed(1)}:1)`);}});});return issues;}
const api={contrast,inspect};if(typeof module!=='undefined')module.exports=api;else root.StudioDesignQuality=api;
})(typeof globalThis!=='undefined'?globalThis:this);
