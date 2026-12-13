/* Tiny local animation controller. The compositor performs the animation;
   this module has no frame loop, timers, external requests or dependencies. */
(()=>{
 const hero=document.querySelector('[data-studio-rain]');if(!hero)return;
 const toggle=hero.querySelector('.studio-rain-toggle');if(!toggle)return;
 const reduced=window.matchMedia('(prefers-reduced-motion: reduce)');
 let visible=!('IntersectionObserver' in window),paused=false;
 try{paused=localStorage.getItem('studio.home.rain.paused')==='1';}catch{}
 const update=()=>{
  const playing=!paused&&!reduced.matches&&visible&&!document.hidden;
  hero.dataset.rainRunning=String(playing);
  toggle.hidden=reduced.matches;
  toggle.textContent=paused?toggle.dataset.resumeLabel:toggle.dataset.pauseLabel;
  toggle.setAttribute('aria-pressed',String(paused));
 };
 toggle.addEventListener('click',()=>{paused=!paused;try{localStorage.setItem('studio.home.rain.paused',paused?'1':'0');}catch{}update();});
 document.addEventListener('visibilitychange',update);
 if(reduced.addEventListener)reduced.addEventListener('change',update);else if(reduced.addListener)reduced.addListener(update);
 if('IntersectionObserver' in window){const observer=new IntersectionObserver(entries=>{visible=entries.some(e=>e.isIntersecting);update();},{threshold:0});observer.observe(hero);}
 update();
})();
