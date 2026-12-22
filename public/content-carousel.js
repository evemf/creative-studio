// Each card owns its preview controls. Without JS, all slides remain horizontally scrollable.
(()=>{
 for(const carousel of document.querySelectorAll('[data-content-carousel]')){
  const slides=[...carousel.querySelectorAll('[data-content-slide]')];
  const controls=carousel.querySelector('[data-carousel-controls]');
  const prev=controls?.querySelector('[data-carousel-prev]'),next=controls?.querySelector('[data-carousel-next]'),count=controls?.querySelector('[data-carousel-count]');
  if(slides.length<2||!prev||!next||!count)continue;
  let index=0;
  const show=i=>{
   index=Math.max(0,Math.min(slides.length-1,i));
   slides.forEach((slide,n)=>{
    if(n!==index)for(const media of slide.querySelectorAll('video,audio'))media.pause();
    slide.hidden=n!==index;
   });
   count.textContent=(index+1)+' / '+slides.length;
   prev.disabled=index===0;next.disabled=index===slides.length-1;
  };
  prev.addEventListener('click',()=>show(index-1));
  next.addEventListener('click',()=>show(index+1));
  show(0);controls.hidden=false;
 }
})();
