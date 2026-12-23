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
  // Only confirmed, available professionals wander. Work and uncertain states return to the desk.
  idleDecision(state,enabled,elapsed,parked,delay=12000){
   if(!enabled||state!=='Disponible')return parked?'return':'hold';
   return !parked&&elapsed>=delay?'rest':'hold';
  },
  // Existing measured seat/rest anchors; follow a side aisle before changing depth.
  sceneWalkPath(from,to){
   const seat=from[0]<25||from[0]>75?from:(to[0]<25||to[0]>75?to:null);
   const aisle=seat?(seat[0]<25?31:72):null;
   const points=aisle===null?[from,to]:[from,[aisle,from[1]],[aisle,to[1]],to];
   return points.filter((p,i)=>i===0||Math.hypot(p[0]-points[i-1][0],p[1]-points[i-1][1])>.05);
  },
  spritePlan(id,preset,inScene){const selected=['blue','gray','green','wine'].includes(preset)?preset:null;const folder=id>10&&selected?'avatars/11/wardrobe/'+selected:'avatars/'+id;return {folder,key:'seat',frames:inScene&&id>10?[1]:[1,2,3,4]};}
 };
 if(typeof module==='object'&&module.exports)module.exports=api;
 else root.StudioOfficeCamera=api;
})(typeof window==='undefined'?globalThis:window);
