'use strict';
const byId=id=>document.getElementById(id);
byId('toggle').onclick=event=>{
  const active=byId('nav').classList.toggle('open');
  event.currentTarget.setAttribute('aria-expanded',String(active));
};
byId('show')?.addEventListener('change',event=>{
  document.querySelector('[name=password]').type=event.target.checked?'text':'password';
});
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
setInterval(updateTime,1000);
