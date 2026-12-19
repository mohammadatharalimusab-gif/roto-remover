<!doctype html><html lang="bn"><head><meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1,user-scalable=no,viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}"><title>Roto Remover — After Effects-style Background Remover</title>
<style>
*{box-sizing:border-box;-webkit-tap-highlight-color:transparent}html,body{margin:0;background:#0b0e11;color:#eef2f0;font-family:system-ui,sans-serif;overscroll-behavior:none}
header{padding:12px 16px;display:flex;justify-content:space-between;align-items:center}h1{font-size:19px;margin:0}h1 span{color:#2ee6a8}
#status{font-size:12px;color:#9fb3a8}.wrap{max-width:1100px;margin:auto;padding:0 12px 40px}
#stage{position:relative;background:repeating-conic-gradient(#222 0 25%,#2c2c2c 0 50%) 0 0/28px 28px;border-radius:16px;overflow:hidden;touch-action:none;aspect-ratio:9/12;max-height:68vh;margin:auto}
@media(min-width:700px){#stage{aspect-ratio:16/9}}
#view{position:absolute;inset:0;width:100%;height:100%;touch-action:none}
#loupe{position:absolute;width:110px;height:110px;border:2px solid #2ee6a8;border-radius:50%;pointer-events:none;display:none;overflow:hidden;background:#000;z-index:5}
#loupe canvas{width:100%;height:100%}
.bar{display:flex;gap:8px;flex-wrap:wrap;margin:12px 0}button,label.btn{background:#18201c;color:#eef2f0;border:1px solid #2a3a32;padding:11px 14px;border-radius:12px;font-size:15px;cursor:pointer}
button.on{background:#2ee6a8;color:#06281b;font-weight:700}button.red.on{background:#ff5a5a;color:#2b0606}
button.primary{background:#2ee6a8;color:#06281b;font-weight:800;flex:1}
.panel{background:#12181d;border:1px solid #22302a;border-radius:16px;padding:14px;margin:12px 0}
.panel h3{margin:0 0 10px;font-size:15px}.row{display:grid;grid-template-columns:110px 1fr 44px;align-items:center;gap:10px;margin:9px 0;font-size:14px}
input[type=range]{width:100%;accent-color:#2ee6a8;height:34px}input[type=file]{display:none}
#scrub{width:100%}#progWrap{display:none;background:#18201c;border:1px solid #2a3a32;border-radius:12px;padding:12px;margin:12px 0}
#progBar{height:16px;background:#0b0e11;border-radius:8px;overflow:hidden}#progFill{height:100%;width:0;background:#2ee6a8;transition:width .6s}
#progText{font-size:15px;margin-top:8px}select,input[type=number]{background:#18201c;color:#eef2f0;border:1px solid #2a3a32;border-radius:10px;padding:10px;font-size:15px}
#exports a{display:block;color:#2ee6a8;padding:9px 0;font-size:16px}
.subject{width:34px;height:34px;border-radius:50%;padding:0}.hint{color:#9fb3a8;font-size:13px;line-height:1.5}
video{width:100%;border-radius:12px;background:#000}
button,label.btn{touch-action:manipulation;min-height:48px}
button:active{transform:scale(.97)}
#objectMatte.on{box-shadow:0 0 0 3px rgba(46,230,168,.45)}
#toast{display:none;background:#123528;border:1px solid #2ee6a8;color:#d8fff0;border-radius:12px;padding:12px 14px;margin:-4px 0 12px;font-size:15px;font-weight:700}
#process.pulse{animation:pulse 1s ease-in-out 3}
@keyframes pulse{50%{box-shadow:0 0 0 6px rgba(46,230,168,.45)}}
</style></head><body>
<header><h1>Roto <span>Remover</span></h1><div id="status">AI চেক হচ্ছে…</div></header>
<div class="wrap">
<div class="bar">
<label class="btn">📹 ভিডিও বাছো<input type="file" id="file" accept="video/*"></label>
<button type="button" id="objectMatte" aria-pressed="false">✨ Object Matte (এক ক্লিক)</button>
<button type="button" id="play">▶ Play</button>
</div>
<div id="toast" role="status" aria-live="polite"></div>
<div id="stage"><canvas id="view"></canvas><div id="loupe"><canvas id="loupeC" width="220" height="220"></canvas></div></div>
<input type="range" id="scrub" min="0" max="1000" value="0">
<div class="bar">
<button type="button" id="brushGreen" aria-pressed="false">🟢 সবুজ ব্রাশ (রাখো)</button>
<button type="button" id="brushRed" class="red" aria-pressed="false">🔴 লাল ব্রাশ (বাদ)</button>
<button id="undo">↩ Undo</button><button id="fit">⛶ Fit</button>
</div>
<p class="hint" id="toolHint">ব্রাশ বন্ধ আছে — ভিডিওতে ট্যাপ করলে Play/Pause হবে। আঁকতে চাইলে আগে সবুজ বা লাল ব্রাশ বাটন চাপো।</p>
<div class="panel"><h3>সাবজেক্ট (একাধিক)</h3><div class="bar" id="subjects"></div>
<button id="addSubject">+ সাবজেক্ট যোগ</button>
<p class="hint">এক আঙুলে ব্রাশ • দুই আঙুলে পিঞ্চ জুম/প্যান • দুই আঙুল ট্যাপ = Undo • ডাবল ট্যাপ = Fit। ব্রাশ আঙুলের ওপরে দেখাবে, লুপে বড় করে দেখা যাবে।</p></div>
<div class="panel"><h3>Refine Edge</h3>
<div class="row"><span>Feather</span><input type="range" id="feather" min="0" max="6" step="0.1" value="1.5"><b id="featherV"></b></div>
<div class="row"><span>Contrast</span><input type="range" id="contrast" min="0" max="1.5" step="0.05" value="0.8"><b id="contrastV"></b></div>
<div class="row"><span>Shift Edge</span><input type="range" id="shift" min="-30" max="30" step="1" value="-5"><b id="shiftV"></b></div>
<div class="row"><span>Reduce Chatter</span><input type="range" id="chatter" min="0" max="1" step="0.05" value="0.6"><b id="chatterV"></b></div>
<div class="row"><span>Brush size</span><input type="range" id="brush" min="8" max="90" step="1" value="34"><b id="brushV"></b></div>
<label><input type="checkbox" id="spill" checked> Spill removal (ধারের রঙ পরিষ্কার)</label></div>
<div class="panel"><h3>ব্যাকগ্রাউন্ড প্রিভিউ</h3><div class="bar">
<button data-bg="checker" class="bg on">Checker</button><button data-bg="green" class="bg">Green</button>
<button data-bg="white" class="bg">White</button><button data-bg="black" class="bg">Black</button>
<label class="btn">ছবি বসাও<input type="file" id="bgFile" accept="image/*"></label></div>
<video id="result" controls playsinline style="display:none"></video><div id="exports"></div></div>
<div class="panel"><h3>প্রসেসিং সেটিং (ফ্রি সার্ভারে ধীর — ছোট ক্লিপ ভালো)</h3>
<div class="row"><span>রেজোলিউশন</span><select id="maxHeight"><option value="480" selected>480p (ডিফল্ট, দ্রুত)</option><option value="720">720p</option><option value="1080">1080p (ধীর)</option></select><b></b></div>
<div class="row"><span>সর্বোচ্চ ফ্রেম</span><input type="number" id="maxFrames" value="40" min="10" max="900" step="10"><b></b></div>
<div class="row"><span>ফ্রেম স্যাম্পল</span><select id="sampleFps"><option value="0">সব ফ্রেম</option><option value="12" selected>12 fps (ডিফল্ট, দ্রুত)</option><option value="8">8 fps (সবচেয়ে দ্রুত)</option></select><b></b></div>
<label><input type="checkbox" id="prores"> ProRes 4444-ও বানাও (অনেক ধীর, বড় ফাইল)</label>
<p class="hint">কীভাবে: ১) ভিডিও বাছো → ২) Object Matte চাপো অথবা সবুজ/লাল ব্রাশ দাও → ৩) নিচের সবুজ বাটন চাপো → ৪) প্রোগ্রেস % শেষ হলে ডাউনলোড লিংক আসবে। পেজ বন্ধ করলেও কাজ চলবে, আবার খুললে প্রোগ্রেস দেখাবে।</p></div>
<div id="progWrap"><div id="progBar"><div id="progFill"></div></div><div id="progText">⏳ শুরু হচ্ছে…</div></div>
<button class="primary" id="process" style="width:100%;padding:16px;font-size:17px">🚀 Propagate + Background Remove</button>
<p class="hint" id="note"></p>
</div>
<video id="src" playsinline muted loop style="display:none"></video>
<script>
const $=id=>document.getElementById(id),stage=$('stage'),cv=$('view'),ctx=cv.getContext('2d'),src=$('src');
let tool=null,subject=0,subjects=['#2ee6a8','#ffb02e','#4da3ff','#ff5ad2'],strokes=[],prompts=[];
let cam={x:0,y:0,s:1},pointers=new Map(),pinch=null,lastTap=0,twoTap=0,bgMode='checker',bgImg=null,drawing=null,downAt=null,tapTimer=null;
function resize(){const r=stage.getBoundingClientRect(),d=devicePixelRatio||1;cv.width=r.width*d;cv.height=r.height*d;draw()}
addEventListener('resize',resize);
fetch('/health',{headers:{'Accept':'application/json'}}).then(r=>readJson(r)).then(h=>{$('status').textContent=h.rvm?'AI Ready • RVM':'AI offline';
 $('note').textContent='Engine: '+(h.engine||'')+(h.sam2?'':' • SAM2/BiRefNet checkpoint এই সার্ভারে নেই — ব্রাশ সংশোধন RVM ম্যাটের ওপর propagate হয়।')}).catch(()=>$('status').textContent='AI offline');
$('file').onchange=e=>{const f=e.target.files[0];if(!f)return;src.src=URL.createObjectURL(f);src.onloadedmetadata=()=>{fit();src.play()}};
function fit(){cam={x:0,y:0,s:1};draw()}$('fit').onclick=fit;
function vidRect(){const r=stage.getBoundingClientRect();if(!src.videoWidth)return{x:0,y:0,w:r.width,h:r.height};
 const sc=Math.min(r.width/src.videoWidth,r.height/src.videoHeight);return{x:(r.width-src.videoWidth*sc)/2,y:(r.height-src.videoHeight*sc)/2,w:src.videoWidth*sc,h:src.videoHeight*sc}}
function draw(){const r=stage.getBoundingClientRect(),d=devicePixelRatio||1;ctx.setTransform(d,0,0,d,0,0);ctx.clearRect(0,0,r.width,r.height);
 if(bgMode!=='checker'){ctx.fillStyle={green:'#00e676',white:'#fff',black:'#000'}[bgMode];ctx.fillRect(0,0,r.width,r.height)}
 if(bgImg)ctx.drawImage(bgImg,0,0,r.width,r.height);
 ctx.save();ctx.translate(r.width/2+cam.x,r.height/2+cam.y);ctx.scale(cam.s,cam.s);ctx.translate(-r.width/2,-r.height/2);
 const v=vidRect();if(src.videoWidth)ctx.drawImage(src,v.x,v.y,v.w,v.h);
 ctx.lineCap='round';for(const st of strokes){ctx.strokeStyle=st.label?'rgba(46,230,168,.85)':'rgba(255,70,70,.9)';ctx.lineWidth=st.size/cam.s;ctx.beginPath();
  st.pts.forEach((p,i)=>i?ctx.lineTo(v.x+p.x*v.w,v.y+p.y*v.h):ctx.moveTo(v.x+p.x*v.w,v.y+p.y*v.h));ctx.stroke()}
 ctx.restore();
 if(src.duration)$('scrub').value=src.currentTime/src.duration*1000;
 requestAnimationFrame(draw)}
resize();
function toNorm(e){const r=stage.getBoundingClientRect();let x=e.clientX-r.left,y=e.clientY-r.top;
 x=(x-r.width/2-cam.x)/cam.s+r.width/2;y=(y-r.height/2-cam.y)/cam.s+r.height/2;const v=vidRect();
 return{x:(x-v.x)/v.w,y:(y-v.y)/v.h,sx:e.clientX-r.left,sy:e.clientY-r.top}}
const OFFSET=64; // brush above finger
stage.addEventListener('pointerdown',e=>{stage.setPointerCapture(e.pointerId);pointers.set(e.pointerId,{x:e.clientX,y:e.clientY});
 const now=performance.now();
 if(pointers.size===2){twoTap=now;drawing=null;const p=[...pointers.values()];
  pinch={d:Math.hypot(p[0].x-p[1].x,p[0].y-p[1].y),mx:(p[0].x+p[1].x)/2,my:(p[0].y+p[1].y)/2,cam:{...cam}};return}
 if(now-lastTap<300){clearTimeout(tapTimer);fit();lastTap=0;downAt=null;return}lastTap=now;
 if(tool===null){downAt={x:e.clientX,y:e.clientY,t:now};return} // no brush: tap = play/pause, never draw
 const n=toNorm({clientX:e.clientX,clientY:e.clientY-OFFSET});
 drawing={label:tool,subject,size:+$('brush').value,pts:[n],frame:Math.round((src.currentTime||0)*24)};
 strokes.push(drawing);loupe(e)});
stage.addEventListener('pointermove',e=>{if(!pointers.has(e.pointerId))return;pointers.set(e.pointerId,{x:e.clientX,y:e.clientY});
 if(pointers.size===2&&pinch){const p=[...pointers.values()],d=Math.hypot(p[0].x-p[1].x,p[0].y-p[1].y),
  mx=(p[0].x+p[1].x)/2,my=(p[0].y+p[1].y)/2,r=stage.getBoundingClientRect();
  const ns=Math.max(.5,Math.min(8,pinch.cam.s*d/pinch.d));
  // zoom around pinch midpoint
  cam.x=mx-r.left-r.width/2-(pinch.mx-r.left-r.width/2-pinch.cam.x)*(ns/pinch.cam.s);
  cam.y=my-r.top-r.height/2-(pinch.my-r.top-r.height/2-pinch.cam.y)*(ns/pinch.cam.s);cam.s=ns;return}
 if(!drawing)return;
 const evts=e.getCoalescedEvents?e.getCoalescedEvents():[e];
 for(const ev of evts){const n=toNorm({clientX:ev.clientX,clientY:ev.clientY-OFFSET});
  const last=drawing.pts[drawing.pts.length-1];
  // smoothing
  drawing.pts.push({x:last.x+(n.x-last.x)*.55,y:last.y+(n.y-last.y)*.55})}
 loupe(e)});
function endPointer(e){const wasTwo=pointers.size===2;pointers.delete(e.pointerId);
 if(tool===null&&downAt&&pointers.size===0){const d=Math.hypot(e.clientX-downAt.x,e.clientY-downAt.y);
  if(d<12&&performance.now()-downAt.t<400){clearTimeout(tapTimer);
   tapTimer=setTimeout(()=>{if(src.videoWidth)src.paused?src.play():src.pause()},320)}
  downAt=null}
 if(wasTwo&&performance.now()-twoTap<250&&pinch&&Math.abs(cam.s-pinch.cam.s)<.02)undo();
 if(pointers.size<2)pinch=null;
 if(drawing&&pointers.size===0){for(const p of drawing.pts.filter((_,i)=>i%3===0))
   prompts.push({frame:drawing.frame,x:p.x,y:p.y,label:drawing.label,subject:drawing.subject,radius:drawing.size/600});
  drawing=null;$('loupe').style.display='none'}}
stage.addEventListener('pointerup',endPointer);stage.addEventListener('pointercancel',endPointer);
stage.addEventListener('touchmove',e=>e.preventDefault(),{passive:false});
function loupe(e){const r=stage.getBoundingClientRect(),L=$('loupe');L.style.display='block';
 L.style.left=Math.min(r.width-118,Math.max(4,e.clientX-r.left-55))+'px';
 L.style.top=Math.max(4,e.clientY-r.top-190)+'px';
 const c=$('loupeC').getContext('2d');c.fillStyle='#000';c.fillRect(0,0,220,220);
 if(src.videoWidth){const n=toNorm({clientX:e.clientX,clientY:e.clientY-OFFSET});
  c.drawImage(src,n.x*src.videoWidth-60,n.y*src.videoHeight-60,120,120,0,0,220,220)}
 c.strokeStyle=tool?'#2ee6a8':'#ff5a5a';c.lineWidth=3;c.beginPath();c.arc(110,110,+$('brush').value/2,0,7);c.stroke()}
function undo(){const st=strokes.pop();if(st)prompts=prompts.filter(p=>p.frame!==st.frame||p.label!==st.label)}
$('undo').onclick=undo;
function setTool(t){tool=(tool===t)?null:t; // tap again to turn brush off
 $('brushGreen').classList.toggle('on',tool===1);$('brushGreen').setAttribute('aria-pressed',tool===1);
 $('brushRed').classList.toggle('on',tool===0);$('brushRed').setAttribute('aria-pressed',tool===0);
 if(tool!==null){$('objectMatte').classList.remove('on');$('objectMatte').setAttribute('aria-pressed','false');
  $('objectMatte').textContent='✨ Object Matte (এক ক্লিক)';$('toast').style.display='none'}
 $('toolHint').textContent=tool===1?'🟢 সবুজ ব্রাশ চালু — যেটা রাখতে চাও তার ওপর আঙুল টানো। বন্ধ করতে বাটনটা আবার চাপো।'
  :tool===0?'🔴 লাল ব্রাশ চালু — যেটা বাদ দিতে চাও তার ওপর আঙুল টানো। বন্ধ করতে বাটনটা আবার চাপো।'
  :'ব্রাশ বন্ধ আছে — ভিডিওতে ট্যাপ করলে Play/Pause হবে। আঁকতে চাইলে আগে সবুজ বা লাল ব্রাশ বাটন চাপো।'}
$('brushGreen').onclick=()=>setTool(1);
$('brushRed').onclick=()=>setTool(0);
$('play').onclick=()=>{src.paused?src.play():src.pause()};
$('scrub').oninput=e=>{if(src.duration)src.currentTime=e.target.value/1000*src.duration};
function renderSubjects(){$('subjects').innerHTML=subjects.map((c,i)=>
 `<button class="subject ${i===subject?'on':''}" data-i="${i}" style="background:${c}">${i+1}</button>`).join('');
 document.querySelectorAll('.subject').forEach(b=>b.onclick=()=>{subject=+b.dataset.i;renderSubjects()})}
renderSubjects();$('addSubject').onclick=()=>{subjects.push('#c792ff');renderSubjects()};
document.querySelectorAll('.bg').forEach(b=>b.onclick=()=>{bgMode=b.dataset.bg;bgImg=null;
 document.querySelectorAll('.bg').forEach(x=>x.classList.toggle('on',x===b))});
$('bgFile').onchange=e=>{const img=new Image();img.onload=()=>bgImg=img;img.src=URL.createObjectURL(e.target.files[0])};
for(const id of['feather','contrast','shift','chatter','brush']){const u=()=>$(id+'V').textContent=$(id).value;$(id).oninput=u;u()}
$('objectMatte').addEventListener('click',()=>{prompts=[];strokes=[];if(tool!==null)setTool(tool);
 const b=$('objectMatte');b.classList.add('on');b.setAttribute('aria-pressed','true');
 b.textContent='✅ Object Matte চালু';
 const t=$('toast');t.textContent='✅ Object Matte চালু হয়েছে — AI নিজে সাবজেক্ট ধরবে। এখন নিচের সবুজ Propagate বাটন চাপো 👇';
 t.style.display='block';
 $('note').textContent='Object Matte: AI নিজে সাবজেক্ট ধরবে। এবার Propagate চাপো।';
 if(navigator.vibrate)navigator.vibrate(40);
 setTimeout(()=>{const p=$('process');p.scrollIntoView({behavior:'smooth',block:'center'});
  p.classList.remove('pulse');void p.offsetWidth;p.classList.add('pulse')},700)});
let pollTimer=null;
function showProgress(d){$('progWrap').style.display='block';
 $('progFill').style.width=(d.progress||0)+'%';
 let t='⏳ '+(d.progress||0)+'% — '+(d.stage||d.status||'');
 if(d.frames_total)t+=` (${d.frames_done||0}/${d.frames_total} ফ্রেম)`;
 if(d.eta_seconds!=null&&d.status==='running')t+=` • আর প্রায় ${Math.ceil(d.eta_seconds/60)} মিনিট`;
 $('progText').textContent=t}
function finishJob(d){clearInterval(pollTimer);localStorage.removeItem('rotoJob');
 $('process').textContent='🚀 Propagate + Background Remove';$('process').disabled=false;
 if(d.status==='done'){showProgress({...d,progress:100,stage:'সম্পন্ন ✅'});
  $('exports').innerHTML=Object.entries(d.exports||{}).map(([n,u])=>`<a href="${u}">⬇ ${n}</a>`).join('');
  if(d.exports&&d.exports['green.mp4']){const res=$('result');res.src=d.exports['green.mp4'];res.style.display='block'}
  $('note').textContent=`✅ ${d.frames} ফ্রেম সম্পন্ন। ওপরের লিংক থেকে Transparent WebM / PNG sequence / Green MP4 নামাও।`;
 }else{showProgress(d);$('note').textContent='❌ '+(d.error||'প্রসেসিং ব্যর্থ — ছোট ক্লিপ/480p দিয়ে আবার চেষ্টা করো')}}
async function readJson(r){const t=await r.text();try{return JSON.parse(t)}catch(e){
 const msg=r.status===413?'ভিডিওটা অনেক বড় — ২০০MB-এর নিচের ছোট ক্লিপ দাও'
  :r.status===419?'সেশন শেষ হয়ে গেছে — পেজটা রিফ্রেশ করে আবার চেষ্টা করো'
  :r.status>=500?'সার্ভারে সমস্যা হয়েছে — একটু পরে আবার চেষ্টা করো'
  :'সার্ভার থেকে অপ্রত্যাশিত উত্তর এসেছে ('+r.status+') — আবার চেষ্টা করো';
 throw new Error(msg)}}
async function pollJob(id){try{const r=await fetch('/status/'+id,{headers:{'Accept':'application/json'}});const d=await readJson(r);
  if(!r.ok)throw new Error(d.error||'status failed');
  if(d.status==='done'||d.status==='error')finishJob(d);else showProgress(d);
 }catch(e){$('progText').textContent='⏳ সংযোগ যাচাই হচ্ছে… কাজ সার্ভারে চলছে, অপেক্ষা করো'}}
function startPolling(id){localStorage.setItem('rotoJob',id);
 $('process').disabled=true;$('process').textContent='⏳ প্রসেস হচ্ছে… প্রোগ্রেস দেখো';
 showProgress({progress:0,stage:'queued — সার্ভারে কাজ শুরু হচ্ছে'});
 clearInterval(pollTimer);pollJob(id);pollTimer=setInterval(()=>pollJob(id),2500)}
$('process').onclick=async()=>{const f=$('file').files[0];if(!f){alert('আগে ভিডিও বাছো');return}
 if(f.size>200*1024*1024){$('note').textContent='❌ ভিডিওটা '+(f.size/1048576).toFixed(0)+'MB — ২০০MB-এর নিচের ছোট ক্লিপ বাছো (২–৩ সেকেন্ডের ক্লিপ সবচেয়ে ভালো)';return}
 $('process').disabled=true;$('process').textContent='⏳ আপলোড হচ্ছে…';
 const fd=new FormData();fd.append('video',f);fd.append('prompts',JSON.stringify(prompts));
 fd.append('settings',JSON.stringify({feather:+$('feather').value,contrast:+$('contrast').value,shift:+$('shift').value,
  chatter:+$('chatter').value,spill:$('spill').checked,max_height:+$('maxHeight').value,
  max_frames:+$('maxFrames').value||40,sample_fps:+$('sampleFps').value,prores:$('prores').checked}));
 try{const r=await fetch('/process',{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:fd});
  const d=await readJson(r);if(!r.ok)throw new Error(d.error||'আপলোড ব্যর্থ — আবার চেষ্টা করো');
  $('note').textContent='✅ আপলোড শেষ, ব্যাকগ্রাউন্ডে প্রসেস চলছে। প্রোগ্রেস % দেখো — পেজ বন্ধ করলেও চলবে।';
  startPolling(d.id);
 }catch(err){$('note').textContent='❌ '+err.message;
  $('process').textContent='🚀 Propagate + Background Remove';$('process').disabled=false}};
const savedJob=localStorage.getItem('rotoJob');if(savedJob)startPolling(savedJob);
</script></body></html>
