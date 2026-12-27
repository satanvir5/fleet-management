<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Terminal</title>
@include('nav')
@php $url ??= "/servers/{$server->id}/terminal"; @endphp
<main><h2>{{ $server->name }} terminal</h2>
<div id="t" style="background:#0c0f14;color:#d6e2d6;font:13px/1.45 Consolas,monospace;height:72vh;overflow:auto;padding:12px;border-radius:8px;white-space:pre-wrap;overflow-wrap:anywhere">
<div id="log">One command at a time,  45 second limit. Up/Down: history. "clear" empties the screen.
</div><div style="display:flex"><span id="p" style="color:#6fd38b"></span><input id="c" autofocus autocomplete="off" spellcheck="false" style="flex:1;background:none;border:0;outline:0;color:inherit;font:inherit;padding:0 6px"></div></div></main>
<script>
const [t,log,p,c]=['t','log','p','c'].map(i=>document.getElementById(i)),hist=[];let cwd=@js($start ?? '/var/www'),i=0,busy=false;
const prompt_=()=>p.textContent=cwd+' #';prompt_();
t.onclick=()=>{if(!getSelection().toString())c.focus()};
c.onkeydown=async e=>{
  if(e.key==='ArrowUp'||e.key==='ArrowDown'){e.preventDefault();i=Math.max(0,Math.min(hist.length,i+(e.key==='ArrowUp'?-1:1)));c.value=hist[i]||'';return}
  if(e.key!=='Enter'||busy||!c.value.trim())return;
  const command=c.value;c.value='';hist.push(command);i=hist.length;
  if(command.trim()==='clear'){log.textContent='';return}
  log.append(p.textContent+' '+command+'\n');busy=true;p.textContent='running…';t.scrollTop=t.scrollHeight;
  try{const r=await fetch('{{ $url }}',{method:'POST',headers:{'Content-Type':'application/json',Accept:'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({command,dir:cwd}),signal:AbortSignal.timeout(75000)});
    const d=await r.json();log.append((r.ok?d.out:d.message)+'\n');if(r.ok)cwd=d.cwd}
  catch(err){log.append('No answer from the server\n')}
  busy=false;prompt_();c.focus();t.scrollTop=t.scrollHeight;
};
</script>
