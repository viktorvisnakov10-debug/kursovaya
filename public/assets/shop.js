'use strict';
const byId=id=>document.getElementById(id);
byId('toggle').onclick=event=>{
  const active=byId('nav').classList.toggle('open');
  event.currentTarget.setAttribute('aria-expanded',String(active));
};
const auth=document.querySelector('.auth form');
if(auth){
  const passwords=auth.querySelectorAll('input[type=password]');
  const submit=auth.querySelector('button');
  byId('show').addEventListener('change',event=>{
    passwords.forEach(field=>field.type=event.target.checked?'text':'password');
  });
  auth.addEventListener('submit',event=>{
    if(submit.disabled) event.preventDefault();
    submit.disabled=true;
  });
  window.addEventListener('pageshow',()=>{
    submit.disabled=false;
    byId('show').checked=false;
    passwords.forEach(field=>field.type='password');
  });
}
const thumbs=document.querySelectorAll('.thumb');
thumbs.forEach(button=>button.onclick=()=>{
  byId('poster').src=button.querySelector('img').src;
  thumbs.forEach(item=>item.setAttribute('aria-pressed',String(item===button)));
});
function updateTime(){
  const now=new Date(), hour=now.getHours();
  byId('clock').textContent=now.toLocaleTimeString('ru-RU');
  const target=document.querySelector('[data-greeting]');
  if(target) target.textContent=hour<5?'Доброй ночи':hour<12?'Доброе утро':hour<18?'Добрый день':'Добрый вечер';
}
updateTime();
let clockTimer=setInterval(updateTime,1000);
const root=document.documentElement;
root.classList.toggle('lite',navigator.hardwareConcurrency<=4 || navigator.deviceMemory<=4 || navigator.connection?.saveData===true);
document.addEventListener('visibilitychange',()=>{
  root.classList.toggle('paused',document.hidden);
  clearInterval(clockTimer);
  if(!document.hidden){
    updateTime();
    clockTimer=setInterval(updateTime,1000);
  }
});
