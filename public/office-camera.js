/* Pure camera geometry shared by the office and offline tests. */
(function(root){
 const clamp=(v,min,max)=>Math.max(min,Math.min(max,v));
 const api={
  coverWidth(width,height){return Math.ceil(Math.max(1,width,height*4/3));},
  containWidth(width,height,ratio=4/3){return Math.max(1,Math.floor(Math.min(width,height*ratio)));},
  sceneSize(width,zoom,ratio){const w=Math.max(1,width*zoom);return {width:w,height:w/ratio};},
  focusZoom(avatarHeight,viewportHeight){return clamp(viewportHeight*.58/Math.max(1,avatarHeight),1.8,4);},
  // Anchors measured against the actual 4:3 office scene: desktop contact point, not label.
  sceneSeats:[[16.4,19.5],[21.5,19.5],[16.4,30.4],[21.5,30.4],[78.7,19.5],[83.8,19.5],[79.2,30.4],[84.3,30.4],[81.1,54.2],[87,54.2],[81.5,67.6],[87.5,67.6]],
  // Panoramic room (2048 × 945): anchors measured at the visible chairs.
  panoramicSeats:[[20.9,25],[26.8,25],[20.4,41],[26.3,41],[74.8,25],[80.6,25],[75,41],[81,41],[23.5,61],[29.3,61],[23.9,80],[30,80],[74.7,61],[80.7,61],[74.3,80],[80.8,80]],
  panoramicRest:[[34,29],[39,29],[34,49],[40,50],[65,29],[69,30],[68,47],[70,48],[36,72],[40,72],[36,86],[40,86],[58,76],[63,76],[65,86],[69,86]],
  panoramicPath(from,to){const aisle=p=>p[0]<50?34:68;const a=aisle(from),b=aisle(to);const pts=[from,[a,from[1]],[a,35],[b,35],[b,to[1]],to];return pts.filter((p,i)=>!i||Math.hypot(p[0]-pts[i-1][0],p[1]-pts[i-1][1])>.05);},
  // Unconfigured professionals with no assigned tasks can participate in visual leisure. Unknown and active work states remain unchanged.
  idleDecision(state,enabled,elapsed,parked,delay=12000){
   if(!enabled||!['Disponible','Sin especialista IA'].includes(state))return parked?'return':'hold';
   return !parked&&elapsed>=delay?'rest':'hold';
  },
  // Existing measured seat/rest anchors; follow a side aisle before changing depth.
  sceneWalkPath(from,to){
   const seat=from[0]<25||from[0]>75?from:(to[0]<25||to[0]>75?to:null);
   const aisle=seat?(seat[0]<25?31:72):null;
   const points=aisle===null?[from,to]:[from,[aisle,from[1]],[aisle,to[1]],to];
   return points.filter((p,i)=>i===0||Math.hypot(p[0]-points[i-1][0],p[1]-points[i-1][1])>.05);
  },
  spritePlan(id,preset,inScene){const selected=['blue','gray','green','wine'].includes(preset)?preset:null;const neutral=id===11||id===12,folder=neutral&&selected?'avatars/11/wardrobe/'+selected:'avatars/'+id;return {folder,key:'seat',frames:inScene&&neutral?[1]:[1,2,3,4]};}
 };
 if(typeof module==='object'&&module.exports)module.exports=api;
 else root.StudioOfficeCamera=api;
})(typeof window==='undefined'?globalThis:window);
