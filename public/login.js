'use strict';
document.querySelectorAll('.auth-reveal').forEach(button=>{
 const field=document.getElementById(button.getAttribute('aria-controls'));
 if(!field)return;
 button.hidden=false;
 button.addEventListener('click',()=>{
  const visible=field.type==='password';
  field.type=visible?'text':'password';
  button.setAttribute('aria-pressed',String(visible));
  button.setAttribute('aria-label',visible?'Ocultar contraseña':'Mostrar contraseña');
 });
});
