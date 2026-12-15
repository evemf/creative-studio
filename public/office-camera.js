/* Pure camera geometry shared by the office and offline tests. */
(function(root){
 const clamp=(v,min,max)=>Math.max(min,Math.min(max,v));
 const api={
  coverWidth(width,height){return Math.ceil(Math.max(1,width,height*4/3));},
  containWidth(width,height){return Math.max(1,Math.floor(Math.min(width,height*4/3)));},
  focusZoom(avatarHeight,viewportHeight){return clamp(viewportHeight*.58/Math.max(1,avatarHeight),1.8,4);},
  spritePlan(id,preset,inScene){const selected=preset||(id===12?'blue':null);const key=id>10&&selected?'11-'+selected:String(id);return inScene&&id<=10?{folder:'sprites',key,frames:[1,2,3,4]}:{folder:'office-cast',key,frames:inScene?[1]:[1,2,3,4]};}
 };
 if(typeof module==='object'&&module.exports)module.exports=api;
 else root.StudioOfficeCamera=api;
})(typeof window==='undefined'?globalThis:window);
