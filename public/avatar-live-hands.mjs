// Local hand and shoulder retargeting helpers.
const clamp=(v,a,b)=>Math.max(a,Math.min(b,v));
const norm=a=>{const n=Math.hypot(...a);return n>1e-6?a.map(x=>x/n):null;};
const cross=(a,b)=>[a[1]*b[2]-a[2]*b[1],a[2]*b[0]-a[0]*b[2],a[0]*b[1]-a[1]*b[0]];
export const FINGERS=Object.freeze(['Thumb','Index','Middle','Ring','Little']);
export function handDirection(points,a,b){
 const p=points?.[a],q=points?.[b];
 if(!p||!q||[p,q].some(v=>[v.x,v.y,v.z].some(n=>!Number.isFinite(n))))return null;
 return norm([q.x-p.x,p.y-q.y,p.z-q.z]);
}
export function palmBasis(points){
 const forward=handDirection(points,0,9),across=handDirection(points,17,5);
 if(!forward||!across)return null;
 const normal=norm(cross(across,forward));if(!normal)return null;
 const right=norm(cross(forward,normal));return right?[right,forward,normal]:null;
}
// Solve both hands jointly: greedy nearest-wrist selection can steal the
// only valid side from the second hand when wrists cross or overlap.
export function handAssignments(result,pose,previous={}){
 const out={},landmarks=result?.landmarks??[],world=result?.worldLandmarks??[],labels=result?.handedness??result?.handednesses??[];
 const valid=p=>p&&Number.isFinite(p.x)&&Number.isFinite(p.y);
 const candidates=landmarks.slice(0,2).map((p,i)=>{
  const w=p?.[0],tag=labels[i]?.[0],label=(tag?.categoryName??tag?.displayName??'').toLowerCase();
  if(!valid(w)||world[i]?.length!==21||!world[i].every(q=>q&&[q.x,q.y,q.z].every(Number.isFinite))||!palmBasis(world[i]))return null;
  const options=['left','right'].flatMap((side,k)=>{
   const a=pose?.[15+k],prior=previous[side];
   const pd=valid(a)&&(a.visibility??1)>.55&&(a.presence??1)>.55?Math.hypot(w.x-a.x,w.y-a.y):Infinity;
   const hd=valid(prior)?Math.hypot(w.x-prior.x,w.y-prior.y)+.045:Infinity;
   const distance=Number.isFinite(pd)?pd:hd;
   if(distance<.19)return [{side,cost:distance+(Number.isFinite(hd)?Math.min(hd,.25)*.12:0)}];
   return !Number.isFinite(distance)&&(tag?.score??0)>=.65&&label===side?[{side,cost:.24}]:[];
  });
  return {i,w,options};
 }).filter(Boolean);
 let best={count:-1,cost:Infinity,pairs:[]};
 function visit(n,used,pairs,cost){
  if(n===candidates.length){
   if(pairs.length>best.count||(pairs.length===best.count&&cost<best.cost))best={count:pairs.length,cost,pairs:[...pairs]};
   return;
  }
  visit(n+1,used,pairs,cost);
  for(const option of candidates[n].options)if(!used.has(option.side)){
   used.add(option.side);pairs.push([candidates[n],option.side]);
   visit(n+1,used,pairs,cost+option.cost);pairs.pop();used.delete(option.side);
  }
 }
 visit(0,new Set(),[],0);
 for(const [{i,w},side] of best.pairs){out[side]=world[i];previous[side]={x:w.x,y:w.y};}
 return out;
}
export function shoulderLift(points){
 const a=points?.[11],b=points?.[12],n=points?.[0];
 if([a,b,n].some(p=>!p||[p.x,p.y,p.z].some(v=>!Number.isFinite(v))||(p.visibility??1)<.55))return null;
 const span=Math.hypot(a.x-b.x,a.z-b.z);
 if(span<.06)return null;
 return {left:(n.y-a.y)/span,right:(n.y-b.y)/span};
}
export function shoulderDelta(p,n){return {left:p&&n?clamp((p.left-n.left)*1.6,-.24,.32):0,right:p&&n?clamp((p.right-n.right)*1.6,-.24,.32):0};}
export function fingerCandidates(side,finger,segment){
 const s=side==='left'?'l':'r',f=FINGERS.indexOf(finger),part=segment===0?'proximal':segment===1?'intermediate':'distal',thumbPart=['metacarpal','proximal','distal'][segment];
 return [side+finger.toLowerCase()+(finger==='Thumb'?thumbPart:part),side+finger.toLowerCase()+(segment+1),'mixamorig'+side+finger.toLowerCase()+(segment+1),'bip01'+s+'finger'+f+(segment?String(segment):''),s+finger.toLowerCase()+(segment+1),finger.toLowerCase()+(segment+1)+s];
}
// Deterministic reference positions for the manual test; not recorded user motion.
export function sampleHand(side='right',gesture='open'){
 const sign=side==='left'?1:-1,p=[{x:0,y:0,z:0}];
 for(let f=0;f<5;f++){
  const x=sign*(.045-f*.022),y=f===0?-.025:-.06;
  const bent=gesture==='fist'||gesture==='point'&&f!==1;
  for(let k=0;k<4;k++){
   const a=k===0?0:bent?Math.min(Math.PI*.85,k*.85):0;
   p.push({x:x+(f===0?sign*k*.012:0),y:y-(bent?Math.sin(a)*.026:k*.027),z:bent?-k*.021:0});
  }
 }
 return p;
}
export function sampleUpperBody(gesture='open'){
 const p=Array.from({length:33},()=>null);
 for(const [i,x,y,z] of [[11,.18,0,0],[12,-.18,0,0],[13,.35,.19,-.02],[14,-.35,.15,-.02],[15,.28,-.04,-.15],[16,-.28,-.09,-.15]])p[i]={x,y,z,visibility:1};
 return {body:p,hands:{left:sampleHand('left',gesture),right:sampleHand('right',gesture)},torso:{yaw:.06,roll:.025},shoulders:{left:.08,right:.03}};
}


/** Procedural presentation gestures driven by speech energy, not claimed motion capture. */
export function spokenGesture(time,energy,delivery='natural',accent=0){
 const t=Math.max(0,Number(time)||0),e=Math.max(0,Math.min(1,Number(energy)||0));
 const strength=delivery==='serious'?.48:delivery==='enthusiastic'?.95:.70;
 const phrase=(1-Math.cos(t*.83+Math.sin(t*.31)))/2,side=Math.sin(t*.46+.4);
 const emphasis=Math.max(0,Math.min(1,Number(accent)||0));
 const activation=Math.min(1,e*.74+emphasis*.45);
 const l=strength*phrase*(.56+.44*side)*activation,r=strength*phrase*(.56-.44*side)*activation;
 const p=Array.from({length:33},()=>null);
 for(const [i,x,y,z] of [[11,.18,0,0],[12,-.18,0,0],[13,.26,.25-l*.10,-.04],[14,-.26,.25-r*.10,-.04],[15,.28-l*.08,.48-l*.42,-.07-l*.19],[16,-.28+r*.08,.48-r*.42,-.07-r*.19]])p[i]={x,y,z,visibility:1};
 return {body:p,hands:{left:sampleHand('left','open'),right:sampleHand('right','open')},torso:{yaw:.055*side*(.25+.75*activation),roll:.018*Math.sin(t*.63)+.018*(l-r)},shoulders:{left:l*.07,right:r*.07}};
}
