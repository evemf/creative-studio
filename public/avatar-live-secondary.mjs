// Bounded, frame-rate independent procedural secondary motion. No inferred biometric signal.
export function springStep(state,target,dt,{frequency=5,damping=.85,limit=.25}={}){
 const safe=(n)=>Number.isFinite(n)?n:0;
 const bound=n=>Math.max(-limit,Math.min(limit,n));
 let x=bound(safe(state?.x)),v=safe(state?.v);
 target=bound(safe(target));dt=Math.max(0,Math.min(.1,safe(dt)));
 const w=2*Math.PI*frequency,n=Math.max(1,Math.ceil(dt*240)),h=dt/n;
 for(let i=0;i<n;i++){v+=(w*w*(target-x)-2*damping*w*v)*h;const next=x+v*h;x=bound(next);if(x!==next)v=0;}
 return {x,v};
}
export function secondaryMotion(previous,pose,dt){
 const clean=n=>Number.isFinite(n)?n:0;
 const yaw=clean(pose?.yaw),pitch=clean(pose?.pitch),roll=clean(pose?.roll);
 const torso=clean(pose?.torso?.roll),lean=clean(pose?.torso?.pitch);
 const old=previous?.pose??{yaw,pitch,roll,torso,lean};
 const elapsed=Math.max(0,Math.min(.1,clean(dt)));
 const speed=(a,b)=>elapsed>0?Math.max(-5,Math.min(5,(a-b)/Math.max(elapsed,.008))):0;
 const sy=speed(yaw,old.yaw),sp=speed(pitch,old.pitch),sr=speed(roll,old.roll);
 const st=speed(torso,old.torso),sl=speed(lean,old.lean);
 const step=(key,target,options)=>elapsed?springStep(previous?.[key],target,elapsed,options):{x:0,v:0};
 return {pose:{yaw,pitch,roll,torso,lean},time:elapsed?(previous?.time??0)+elapsed:0,
 hairX:step('hairX',-sp*.055,{frequency:3.3,limit:.22}),
 hairZ:step('hairZ',sy*.035+sr*.055,{frequency:3.1,limit:.24}),
 ear:step('ear',sy*.07+sr*.045,{frequency:4,limit:.28}),
 cloth:step('cloth',st*.04+sl*.035,{frequency:4.5,limit:.10})};
}
