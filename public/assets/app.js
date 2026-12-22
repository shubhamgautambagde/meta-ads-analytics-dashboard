// Vanilla JS enhancements only; every feature works without it.
document.querySelectorAll('form[data-confirm]').forEach(f=>{
  f.addEventListener('submit',e=>{ if(!confirm(f.dataset.confirm)) e.preventDefault(); });
});
// Client-side table filter (progressive enhancement)
document.querySelectorAll('.tablewrap table').forEach(t=>{
  if(t.rows.length<8) return;
  const input=document.createElement('input');
  input.placeholder='Filter rows…'; input.setAttribute('aria-label','Filter table rows');
  input.style.cssText='margin:10px 0;max-width:280px';
  t.parentNode.before(input);
  input.addEventListener('input',()=>{
    const q=input.value.toLowerCase();
    [...t.rows].slice(1).forEach(r=>r.style.display=r.textContent.toLowerCase().includes(q)?'':'none');
  });
});
