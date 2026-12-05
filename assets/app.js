// Kebun G5 - logika tampilan sama dengan "Kebun G5.html" (acuan), penyimpanan lewat api.php (MySQL)
// Kondisi & kategori diambil dari database (tabel kondisi & kategori)
const API="api.php?k="+encodeURIComponent(window.KEBUN_ID||"");
const $=s=>document.querySelector(s);
const esc=s=>String(s??"").replace(/[&<>"']/g,c=>({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"}[c]));
const pad=n=>String(n).padStart(2,"0");
const fmtD=d=>d.getFullYear()+"-"+pad(d.getMonth()+1)+"-"+pad(d.getDate());
const parse=s=>{const[a,b,c]=s.split("-").map(Number);return new Date(a,b-1,c)};
const add=(s,n)=>{const d=parse(s);d.setDate(d.getDate()+n);return fmtD(d)};
const diff=(a,b)=>Math.round((parse(b)-parse(a))/864e5);
const today=()=>fmtD(new Date());
const tgl=(s,o)=>parse(s).toLocaleDateString("id-ID",o||{day:"numeric",month:"short",year:"numeric"});

// kondisi, kategori, jenis, jenis panen & status = pilihan global yang diatur admin (/adminsakti)
// p.status = tipe status ("aktif"/"selesai"/"rencana"), p.st = id status pilihan admin
// p.jp = id jenis panen, p.tetap = true kalau tidak otomatis selesai walau tanggal panen lewat
let S={plants:[],places:[],notes:[],kondisi:[],kategori:[],jenis:[],panen:[],status:[]};
let lastJ="",pending=0;
const KOND0={id:"",nama:"-",warna:"#587263",perlu:false};
const kond=id=>S.kondisi.find(x=>x.id===id)||KOND0;
const katName=id=>(S.kategori.find(x=>x.id===id)||{}).nama||"-";
const jName=id=>(S.jenis.find(x=>x.id===id)||{}).nama||"";
const stName=id=>(S.status.find(x=>x.id===id)||{}).nama||"";
// nama status hanya perlu ditampilkan kalau ada lebih dari satu status bertipe sama
const stLabel=p=>S.status.filter(x=>x.tipe===p.status).length>1?stName(p.st):"";
const stFirst=tipe=>(S.status.find(x=>x.tipe===tipe)||S.status[0]||{}).id||"";
const stTipe=id=>(S.status.find(x=>x.id===id)||{}).tipe||"aktif";
const jpOf=p=>S.panen.find(x=>x.id===p.jp)||{};
const berulang=p=>!!jpOf(p).berulang;
const jpFirst=()=>(S.panen.find(x=>!x.berulang)||S.panen[0]||{}).id||"";
const ulang=p=>berulang(p)?` <span title="${esc(jpOf(p).nama)}">🔁</span>`:"";
const kondOpts=val=>S.kondisi.map(k=>`<option value="${k.id}" ${k.id===val?"selected":""}>${esc(k.nama)}</option>`).join("");
const aktif=p=>p.status!=="rencana";
// selesai: status bertipe selesai, atau sekali panen yang tanggal panennya sudah lewat (kecuali ditandai tetap aktif)
const selesai=p=>p.status==="selesai"||(p.status==="aktif"&&!p.tetap&&!berulang(p)&&!!dates(p).panen&&today()>dates(p).panen);
const berjalan=p=>aktif(p)&&!selesai(p);
const tIcon=id=>{const t=S.places.find(x=>x.id===id);return t?(t.ikon||"📍"):"❔"};
const umur=p=>p.semai&&today()>=p.semai?diff(p.semai,today())+" hari":"";
const tName=id=>(S.places.find(x=>x.id===id)||{}).nama||"-";
function fillSel(sel,blank,val){$(sel).innerHTML=(blank?`<option value="">Tidak ada</option>`:"")+S.places.map(x=>`<option value="${x.id}">${esc(x.nama)}</option>`).join("");$(sel).value=val||""}
let cal={y:new Date().getFullYear(),m:new Date().getMonth()},sel=null,katF="",editP=null,editN=null,lastDay=today();

// ===== komunikasi dengan server =====
function setSync(t){$("#sync").textContent=t}
const jam=()=>new Date().toLocaleTimeString("id-ID",{hour12:false,hour:"2-digit",minute:"2-digit"}).replace(/\./g,":");
function applyState(st){
  const j=JSON.stringify(st);if(j===lastJ)return false;
  S={plants:st.plants||[],places:st.places||[],notes:st.notes||[],kondisi:st.kondisi||[],kategori:st.kategori||[],jenis:st.jenis||[],panen:st.panen||[],status:st.status||[]};lastJ=j;renderAll();return true}
// notifikasi singkat di bawah layar
let toastT=null;
function toast(msg,err){const t=$("#toast");t.textContent=msg;t.classList.toggle("err",!!err);t.classList.add("show");
  clearTimeout(toastT);toastT=setTimeout(()=>t.classList.remove("show"),err?4500:2500)}
async function req(opt){
  opt.headers={...(opt.headers||{}),"X-CSRF-Token":window.CSRF||""};opt.credentials="same-origin";
  let r;try{r=await fetch(API,opt)}catch(e){const x=new Error("Koneksi ke server terputus");x.retry=true;throw x}
  if(r.status>=500||r.status===0){const x=new Error("Server sedang bermasalah (HTTP "+r.status+")");x.retry=true;throw x}
  if(r.status===401){location.href="login.php";throw new Error("Sesi login berakhir")}
  const j=await r.json().catch(()=>({ok:false,error:"Respon server tidak valid (HTTP "+r.status+")"}));
  if(!r.ok||!j.ok)throw new Error(j.error||"HTTP "+r.status);
  return j.state}
async function loadState(quiet){
  try{applyState(await req({cache:"no-store"}));setSync("Tersinkron dengan server · "+jam())}
  catch(e){if(!quiet)setSync("Gagal memuat data: "+e.message)}}
// kirim perubahan ke server, lalu tampilkan data terbaru dari database.
// Koneksi putus / server error: dicoba lagi tiap 8 detik (maks. 5 kali) tanpa membuang perubahan di layar.
const RETRY_MS=8000,RETRY_MAX=5;
async function run(action,data){
  const aksi=action.endsWith(".delete")?"dihapus":action.endsWith(".save")&&!data.id?"ditambahkan":"diubah";
  pending++;setSync("Menyimpan...");
  try{
    for(let n=0;;n++){
      try{applyState(await req({method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({action,data})}));setSync("Tersimpan di server · "+jam());toast("Data berhasil "+aksi);return}
      catch(e){if(!e.retry||n>=RETRY_MAX)throw e;setSync("Belum tersimpan ke server, mencoba lagi... ("+(n+1)+"/"+RETRY_MAX+")");await new Promise(r=>setTimeout(r,RETRY_MS))}
    }}
  catch(e){setSync("Gagal menyimpan: "+e.message);toast("Gagal: "+e.message,true);lastJ="";await loadState(true)}
  finally{pending--}}

function dates(p){const pindah=p.pm||(p.semai?add(p.semai,p.ls):"");return{semai:p.semai||"",pindah,panen:p.panenM||(pindah?add(pindah,p.lp):"")}}
function fase(p){const d=dates(p),t=today();
  if(p.status==="rencana")return"Rencana tanam";
  if(!d.semai)return d.panen?(t<d.panen?"Panen "+rel(d.panen):t===d.panen?"Panen hari ini":"Siap panen"):"Tanggal belum diisi";
  if(t<p.semai)return"Belum mulai";
  if(t<d.pindah)return"Semai, hari ke-"+(diff(p.semai,t)+1)+" dari "+diff(p.semai,d.pindah);
  if(t<d.panen)return"Tumbuh, hari ke-"+(diff(d.pindah,t)+1)+" dari "+p.lp;
  return t===d.panen?"Panen hari ini":"Siap panen"}
const rel=(s)=>{const n=diff(today(),s);return n===0?"hari ini":n>0?n+" hari lagi":Math.abs(n)+" hari lalu"};

function renderStats(){
  const t=today(),P=S.plants.filter(berjalan);
  const semai=P.filter(p=>dates(p).pindah&&t<dates(p).pindah).length;
  const siap=P.filter(p=>dates(p).panen&&t>=dates(p).panen).length;
  const perlu=P.filter(p=>kond(p.k).perlu).length;
  $("#stats").innerHTML=[[P.length,"Total tanaman"],[semai,"Masih di semai"],[siap,"Siap panen"],[perlu,"Perlu perhatian atau sakit"],[S.plants.filter(p=>!aktif(p)).length,"Rencana tanam"],[S.plants.filter(selesai).length,"Tanaman selesai"]].map(a=>`<div class="stat"><b>${a[0]}</b><span>${a[1]}</span></div>`).join("");
}

function renderTable(){
  const tb=$("#tb");
  const L=rows(),D=rows(true);fillFilters();if(!L.length&&!D.length){tb.innerHTML=`<tr><td colspan="7" class="empty">${S.plants.filter(aktif).length?"Tidak ada tanaman yang cocok dengan filter.":"Belum ada tanaman. Klik “Tambah tanaman” untuk mulai mencatat."}</td></tr>`;return}
  const rowHtml=p=>{const d=dates(p),c=kond(p.k).warna,sl=selesai(p);
    return`<tr data-id="${p.id}"${sl?' class="done"':""}>
    <td><span class="nm">${esc(p.nama)}</span><small class="fase">${[stLabel(p),umur(p),p.semai?tgl(p.semai,{day:"numeric",month:"long",year:"numeric"}):""].filter(Boolean).join(" · ")}</small></td>
    <td>${esc(jName(p.jenis))}</td>
    <td class="ic" title="${esc(tName(p.tempatId)+(p.jumlah?" · "+p.jumlah+" lubang":""))}">${tIcon(p.tempatId)}</td>
    <td>${d.pindah?tgl(d.pindah):"-"}</td>
    <td>${d.panen?tgl(d.panen):"-"}<small>${[berulang(p)?jpOf(p).nama:"",d.panen?rel(d.panen):""].filter(Boolean).map(esc).join(" · ")}</small></td>
    <td><select data-f="k" style="color:#fff;background:${c};border-color:${c}">${kondOpts(p.k)}</select>
      <input class="cn" data-f="kn" value="${esc(p.kn)}" placeholder="Catatan kondisi..."></td>
    <td style="white-space:nowrap"><button class="btn ghost sm" data-a="${sl?"undo":"done"}">${sl?"Aktifkan lagi":"Selesai"}</button> <button class="btn ghost sm" data-a="edit">Ubah</button> <button class="btn ghost sm" data-a="del">Hapus</button></td></tr>`};
  tb.innerHTML=L.map(rowHtml).join("")+(D.length?`<tr class="grp"><td colspan="7">Tanaman Selesai (${D.length})</td></tr>`+D.map(rowHtml).join(""):"");
}

function events(){
  const m={};
  S.plants.filter(aktif).forEach(p=>{const d=dates(p);
    [["semai",d.semai,"Semai"],["pindah",d.pindah,"Pindah"],["panen",d.panen,"Panen"]].forEach(([t,dt,l])=>{if(!dt)return;(m[dt]=m[dt]||[]).push({t,l,n:p.nama+(p.tempatId?" ("+tName(p.tempatId)+")":"")})})});
  return m;
}

function renderCal(){
  const {y,m}=cal,ev=events(),t=today();
  $("#mt").textContent=new Date(y,m,1).toLocaleDateString("id-ID",{month:"long",year:"numeric"});
  const first=new Date(y,m,1),off=(first.getDay()+6)%7,start=new Date(y,m,1-off);
  let h=["Sen","Sel","Rab","Kam","Jum","Sab","Min"].map(d=>`<div class="dow">${d}</div>`).join("");
  for(let i=0;i<42;i++){
    const d=new Date(start);d.setDate(start.getDate()+i);const k=fmtD(d),e=ev[k]||[];
    if(i>=35&&d.getMonth()!==m)break;
    h+=`<div class="day ${d.getMonth()!==m?"o":""} ${k===t?"today":""} ${k===sel?"sel":""}" data-d="${k}"><div class="n">${d.getDate()}</div>`+
      e.slice(0,3).map(x=>`<span class="ev t-${x.t}" title="${esc(x.l+": "+x.n)}">${x.l}: ${esc(x.n)}</span>`).join("")+(e.length>3?`<span class="n">+${e.length-3} lagi</span>`:"")+`</div>`;
  }
  $("#cg").innerHTML=h;
  const di=$("#dayInfo");
  if(sel&&ev[sel]){di.hidden=false;di.innerHTML=`<h3>${tgl(sel,{weekday:"long",day:"numeric",month:"long",year:"numeric"})}</h3>`+ev[sel].map(x=>`<div class="ag"><span class="badge t-${x.t}">${x.l}</span> ${esc(x.n)}</div>`).join("")}
  else if(sel){di.hidden=false;di.innerHTML=`<h3>${tgl(sel,{weekday:"long",day:"numeric",month:"long",year:"numeric"})}</h3><div class="fase">Tidak ada jadwal di hari ini.</div>`}
  else di.hidden=true;

  // timeline
  const t0=today();
  const TL=S.plants.filter(p=>berjalan(p)&&dates(p).semai&&dates(p).panen);
  $("#tl").innerHTML=TL.length?TL.map(p=>{const d=dates(p),tot=Math.max(1,diff(d.semai,d.panen)),a=Math.max(0,diff(d.semai,d.pindah))/tot*100;
    const pos=Math.min(100,Math.max(0,diff(d.semai,t0)/tot*100));
    return`<div class="tl"><div class="top"><b>${esc(p.nama)}${p.tempatId?" ("+esc(tName(p.tempatId))+")":""}</b><span class="fase">${esc(fase(p))}</span></div>
    <div class="track"><div class="a" style="width:${a}%"></div><div class="b" style="width:${100-a}%"></div><div class="now" style="left:calc(${pos}% - 1px)" title="Hari ini"></div></div>
    <div class="dts"><span>Semai ${tgl(d.semai,{day:"numeric",month:"short"})}</span><span>Pindah ${tgl(d.pindah,{day:"numeric",month:"short"})}</span><span>Panen ${tgl(d.panen,{day:"numeric",month:"short"})}</span></div></div>`}).join("")
    +`<div class="legend"><span><i class="t-semai"></i>Fase semai</span><span><i class="t-pindah"></i>Fase tumbuh</span><span><i style="background:var(--ink)"></i>Hari ini</span></div>`
    :`<div class="empty">Belum ada tanaman.</div>`;

  // agenda
  const up=[];Object.entries(ev).forEach(([k,l])=>{if(k>=t0)l.forEach(x=>up.push({k,...x}))});
  up.sort((a,b)=>a.k.localeCompare(b.k));
  $("#ag").innerHTML=up.length?up.slice(0,12).map(x=>`<div class="ag"><span class="dd">${tgl(x.k,{day:"numeric",month:"short"})}</span><span class="badge t-${x.t}">${x.l}</span><span>${esc(x.n)}</span><span class="in">${rel(x.k)}</span></div>`).join(""):`<div class="empty">Tidak ada jadwal mendatang.</div>`;
}

function renderNotes(){
  if(katF&&!S.kategori.some(k=>k.id===katF))katF="";
  const ks=[{id:"",nama:"Semua"},...S.kategori];
  $("#chips").innerHTML=ks.map(k=>`<button class="chip ${k.id===katF?"on":""}" data-k="${k.id}">${esc(k.nama)}</button>`).join("");
  const L=S.notes.filter(n=>!katF||n.k===katF);
  $("#notes").innerHTML=L.length?L.map(n=>`<div class="note" data-id="${n.id}"><h4>${esc(n.j)}</h4><div class="k">${esc(katName(n.k))}</div><p>${esc(n.i)}</p><button class="btn ghost sm" data-a="edit">Ubah</button> <button class="btn ghost sm" data-a="del">Hapus</button></div>`).join(""):`<div class="empty" style="grid-column:1/-1">Belum ada catatan di kategori ini.</div>`;
}

function renderAll(){renderStats();renderTable();renderPlaces();renderPlan();renderCal();renderNotes()}

// nav
$("#nav").onclick=e=>{const b=e.target.closest("button");if(!b)return;
  document.querySelectorAll("#nav button").forEach(x=>x.classList.toggle("on",x===b));
  ["tabel","tmp","kal","cat"].forEach(v=>$("#v-"+v).hidden=v!==b.dataset.v)};

// table events
$("#tb").addEventListener("change",e=>{const r=e.target.closest("tr"),f=e.target.dataset.f;if(!r||!f)return;
  const p=S.plants.find(x=>x.id===r.dataset.id);p[f]=e.target.value;renderAll();
  run("plant.patch",{id:p.id,f,v:e.target.value})});
$("#tb").addEventListener("click",e=>{const a=e.target.dataset.a,r=e.target.closest("tr");if(!a)return;
  const p=S.plants.find(x=>x.id===r.dataset.id);
  if(a==="del"){ask("Hapus "+p.nama+"?").then(ok=>{if(ok)run("plant.delete",{id:p.id})})}
  else if(a==="done")run("plant.done",{id:p.id});
  else if(a==="undo")run("plant.undo",{id:p.id});
  else openP(p)});

// plant dialog
function openP(p,preS){$("#p-k").innerHTML=kondOpts();editP=p?p.id:null;$("#dpt").textContent=p?"Ubah tanaman":"Tambah tanaman";
  $("#p-jenis").innerHTML=`<option value="">Pilih jenis</option>`+S.jenis.map(j=>`<option value="${j.id}">${esc(j.nama)}</option>`).join("");
  $("#p-nama").value=p?p.nama:"";$("#p-jenis").value=p?p.jenis:((S.jenis[0]||{}).id||"");fillSel("#p-tempat",false,p?p.tempatId:"");$("#p-jml").value=p?(p.jumlah||""):"";$("#p-st").innerHTML=S.status.map(s=>`<option value="${s.id}">${esc(s.nama)}</option>`).join("");$("#p-st").value=p?(p.status==="aktif"&&selesai(p)?stFirst("selesai"):p.st):stFirst(preS||"aktif");
  $("#p-jp").innerHTML=S.panen.map(x=>`<option value="${x.id}">${esc(x.nama)}</option>`).join("");$("#p-jp").value=p?p.jp:jpFirst();fillSel("#p-pk",true,p?p.pindahKe:"");$("#p-pn").value=p?(p.panenM||""):"";
  $("#p-semai").value=p?p.semai:(preS==="rencana"?"":today());
  $("#p-ls").value=p?p.ls:10;$("#p-lp").value=p?p.lp:30;$("#p-pm").value=p?p.pm:"";$("#p-k").value=p?p.k:((S.kondisi[0]||{}).id||"");$("#p-kn").value=p?p.kn:"";
  $("#dp").showModal()}
$("#addP").onclick=()=>openP();
$("#fp").addEventListener("submit",e=>{
  if(e.submitter&&e.submitter.value!=="ok")return;
  const o={nama:$("#p-nama").value.trim(),jenis:$("#p-jenis").value,tempatId:$("#p-tempat").value,jumlah:+$("#p-jml").value||"",st:$("#p-st").value,jp:$("#p-jp").value,tetap:tetapVal(),pindahKe:$("#p-pk").value,panenM:$("#p-pn").value,semai:$("#p-semai").value,ls:+$("#p-ls").value||0,lp:+$("#p-lp").value||1,pm:$("#p-pm").value,k:$("#p-k").value,kn:$("#p-kn").value.trim()};
  run("plant.save",{id:editP,...o})});

// notes
function openN(n){editN=n?n.id:null;$("#dnt").textContent=n?"Ubah catatan":"Tambah catatan";
  $("#n-k").innerHTML=S.kategori.map(k=>`<option value="${k.id}">${esc(k.nama)}</option>`).join("");
  $("#n-j").value=n?n.j:"";$("#n-k").value=n?n.k:(katF||(S.kategori[0]||{}).id||"");$("#n-i").value=n?n.i:"";$("#dn").showModal()}
$("#addN").onclick=()=>openN();
// "Sedang ditanam" dipilih untuk tanaman yang tadinya selesai = tetap aktif walau tanggal panen lewat
function tetapVal(){const old=editP&&S.plants.find(x=>x.id===editP);return stTipe($("#p-st").value)==="aktif"&&!!old&&(selesai(old)||!!old.tetap)}
$("#fn").addEventListener("submit",e=>{
  if(e.submitter&&e.submitter.value!=="ok")return;
  const o={j:$("#n-j").value.trim(),k:$("#n-k").value,i:$("#n-i").value.trim()};
  run("note.save",{id:editN,...o})});
$("#notes").onclick=e=>{const a=e.target.dataset.a,c=e.target.closest(".note");if(!a)return;
  const n=S.notes.find(x=>x.id===c.dataset.id);
  if(a==="del"){ask("Hapus catatan ini?").then(ok=>{if(ok)run("note.delete",{id:n.id})})}else openN(n)};
$("#chips").onclick=e=>{const k=e.target.dataset.k;if(k!==undefined){katF=k;renderNotes()}};

document.querySelectorAll("[data-close]").forEach(b=>b.onclick=()=>b.closest("dialog").close());

// calendar nav
$("#pv").onclick=()=>{cal.m--;if(cal.m<0){cal.m=11;cal.y--}renderCal()};
$("#nx").onclick=()=>{cal.m++;if(cal.m>11){cal.m=0;cal.y++}renderCal()};
$("#tdy").onclick=()=>{const n=new Date();cal={y:n.getFullYear(),m:n.getMonth()};sel=today();renderCal()};
$("#cg").onclick=e=>{const d=e.target.closest(".day");if(d){sel=d.dataset.d;renderCal()}};

// tempat tanam & rencana
function renderPlaces(){
  const el=$("#places");
  if(!S.places.length){el.innerHTML=`<div class="empty">Belum ada tempat tanam. Klik “Tambah tempat”.</div>`;return}
  el.innerHTML=S.places.map(t=>{
    const A=S.plants.filter(p=>p.tempatId===t.id&&berjalan(p)),R=S.plants.filter(p=>p.tempatId===t.id&&!aktif(p));
    const lub=A.reduce((s,p)=>s+(+p.jumlah||0),0);
    return`<div class="place" data-id="${t.id}"><div class="ph"><div><h3>${tIcon(t.id)} ${esc(t.nama)}</h3><div class="k">${A.length} tanaman${lub?", "+lub+" lubang terisi":""}${R.length?", "+R.length+" rencana":""}${t.ket?"<br>"+esc(t.ket):""}</div></div><div style="white-space:nowrap"><button class="btn ghost sm" data-a="edit">Ubah</button> <button class="btn ghost sm" data-a="del">Hapus</button></div></div>`+
    (A.length?A.map(p=>{const d=dates(p),c=kond(p.k).warna;
      return`<div class="pi"><span class="dot" style="background:${c}" title="${esc(kond(p.k).nama)}"></span><span><b>${esc(p.nama)}</b>${ulang(p)}${p.jumlah?" ("+p.jumlah+")":""}${p.pindahKe?`<small>Nanti pindah ke ${esc(tName(p.pindahKe))}</small>`:""}</span><span class="in">${d.panen?"Panen "+tgl(d.panen,{day:"numeric",month:"short"}):"Panen belum diatur"}</span></div>`}).join(""):`<div class="fase">Belum ada tanaman aktif.</div>`)+
    (R.length?`<div class="rh">Rencana tanam</div>`+R.map(p=>`<div class="pi plan"><span class="dot"></span><span>${esc(p.nama)}${ulang(p)}${p.jumlah?" ("+p.jumlah+")":""}</span></div>`).join(""):"")+`</div>`}).join("");
}
function renderPlan(){
  const R=S.plants.filter(p=>!aktif(p));
  $("#plan").innerHTML=R.length?R.map(p=>`<tr data-id="${p.id}"><td><span class="nm">${esc(p.nama)}</span>${stLabel(p)?`<small class="fase">${esc(stLabel(p))}</small>`:""}</td><td>${p.jumlah||"-"}</td><td>${esc(tName(p.tempatId))}</td><td style="white-space:nowrap"><button class="btn sm" data-a="start">Mulai tanam</button> <button class="btn ghost sm" data-a="edit">Ubah</button> <button class="btn ghost sm" data-a="del">Hapus</button></td></tr>`).join(""):`<tr><td colspan="4" class="empty">Belum ada rencana tanam.</td></tr>`;
}
let editT=null;
function openT(t){editT=t?t.id:null;$("#dtt").textContent=t?"Ubah tempat":"Tambah tempat";$("#t-nama").value=t?t.nama:"";$("#t-ket").value=t?(t.ket||""):"";$("#t-ikon").value=t?(t.ikon||""):"";$("#dtm").showModal()}
$("#addT").onclick=()=>openT();
$("#addR").onclick=()=>openP(null,"rencana");
$("#ft").addEventListener("submit",e=>{
  if(e.submitter&&e.submitter.value!=="ok")return;
  const o={nama:$("#t-nama").value.trim(),ket:$("#t-ket").value.trim(),ikon:$("#t-ikon").value.trim()};
  run("place.save",{id:editT,...o})});
$("#places").addEventListener("click",e=>{const a=e.target.dataset.a,c=e.target.closest(".place");if(!a||!c)return;
  const t=S.places.find(x=>x.id===c.dataset.id);
  if(a==="edit")return openT(t);
  const n=S.plants.filter(p=>p.tempatId===t.id).length;
  ask("Hapus "+t.nama+"?"+(n?" "+n+" tanaman di sini akan jadi tanpa tempat.":"")).then(ok=>{if(ok)run("place.delete",{id:t.id})})});
$("#plan").addEventListener("click",e=>{const a=e.target.dataset.a,r=e.target.closest("tr");if(!a||!r)return;
  const p=S.plants.find(x=>x.id===r.dataset.id);
  if(a==="del"){ask("Hapus rencana "+p.nama+"?").then(ok=>{if(ok)run("plant.delete",{id:p.id})})}
  else if(a==="edit")openP(p);
  else run("plant.start",{id:p.id,today:today()})});

// realtime clock
function tick(){const n=new Date();
  $("#clk").textContent=n.toLocaleTimeString("id-ID",{hour12:false}).replace(/\./g,":");
  $("#dt").textContent=n.toLocaleDateString("id-ID",{weekday:"long",day:"numeric",month:"long",year:"numeric"});
  const t=today();if(t!==lastDay){lastDay=t;renderAll()}}

// konfirmasi di dalam halaman
function ask(msg,ok,no){return new Promise(res=>{const d=$("#dc");$("#dc-m").textContent=msg;$("#dc-ok").textContent=ok||"Hapus";$("#dc-ok").style.background=ok?"":"var(--red)";$("#dc-no").textContent=no||"Batal";d.returnValue="";d.onclose=()=>res(d.returnValue==="ok");d.showModal()})}

// filter & urutan tabel pertumbuhan
const flt={nama:[],jenis:[],tempat:[],urut:""};
const umurN=p=>p.semai&&today()>=p.semai?diff(p.semai,today()):null;
function rows(done){
  let L=S.plants.filter(p=>done?selesai(p):berjalan(p)).filter(p=>(!flt.nama.length||flt.nama.includes(p.nama))&&(!flt.jenis.length||flt.jenis.includes(p.jenis))&&(!flt.tempat.length||flt.tempat.includes(p.tempatId)));
  const key={"umur-desc":p=>{const u=umurN(p);return u==null?null:-u},"umur-asc":umurN,pindah:p=>dates(p).pindah||null,panen:p=>dates(p).panen||null}[flt.urut];
  if(key)L=L.map((p,i)=>[p,key(p),i]).sort((a,b)=>(a[1]==null)-(b[1]==null)||(a[1]==null?0:a[1]<b[1]?-1:a[1]>b[1]?1:0)||a[2]-b[2]).map(a=>a[0]);
  return L}
function fillFilters(){
  const A=S.plants.filter(aktif);
  const u=a=>[...new Set(a.filter(Boolean))].sort((x,y)=>x.localeCompare(y));
  const opt=(sel,vals,cur)=>{const keep=cur.filter(c=>vals.some(x=>x[0]===c));$(sel).innerHTML=vals.map(([v,l])=>`<button type="button" class="chip ${keep.includes(v)?"on":""}" data-v="${esc(v)}">${esc(l)}</button>`).join("")||`<span class="fase">Belum ada data</span>`;return keep};
  flt.nama=opt("#c-nama",u(A.map(p=>p.nama)).map(v=>[v,v]),flt.nama);
  flt.jenis=opt("#c-jenis",[...new Set(A.map(p=>p.jenis).filter(Boolean))].map(v=>[v,jName(v)]).sort((x,y)=>x[1].localeCompare(y[1])),flt.jenis);
  flt.tempat=opt("#c-tempat",S.places.map(t=>[t.id,tIcon(t.id)+" "+t.nama]),flt.tempat);
  $("#f-urut").value=flt.urut;
  const n=flt.nama.length+flt.jenis.length+flt.tempat.length;
  $("#f-toggle").textContent="Filter"+(n?" ("+n+")":"")+($("#flt").classList.contains("closed")?" ▾":" ▴");
  $("#f-reset").hidden=!(n||flt.urut);
}
$("#flt").addEventListener("click",e=>{const b=e.target.closest(".chip");if(!b)return;const g=b.parentElement.id.slice(2),v=b.dataset.v;flt[g]=flt[g].includes(v)?flt[g].filter(x=>x!==v):[...flt[g],v];renderTable()});
$("#f-urut").addEventListener("change",e=>{flt.urut=e.target.value;renderTable()});
$("#f-toggle").onclick=()=>{$("#flt").classList.toggle("closed");fillFilters()};
$("#f-reset").onclick=()=>{Object.assign(flt,{nama:[],jenis:[],tempat:[],urut:""});renderTable()};

// sinkronisasi antarperangkat: ambil data terbaru dari server secara berkala,
// kecuali sedang menyimpan, ada dialog terbuka, atau sedang mengetik di tabel
setInterval(()=>{
  if(document.hidden||pending||document.querySelector("dialog[open]")||(document.activeElement&&document.activeElement.closest("#tb")))return;
  loadState(true)},15000);
document.addEventListener("visibilitychange",()=>{if(!document.hidden&&!pending)loadState(true)});

// mulai
if(window.INITIAL_STATE){applyState(window.INITIAL_STATE);setSync("Tersinkron dengan server · "+jam())}
else{renderAll();loadState()}
tick();setInterval(tick,1000);
