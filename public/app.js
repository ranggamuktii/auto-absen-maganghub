(()=>{
const $=s=>document.querySelector(s),$$=s=>[...document.querySelectorAll(s)];
const AK='maganghub_auth_session',SK='maganghub_user_suggestions',DEF={location:'Karawang',latitude:-6.370891,longitude:107.272352};
let CRON='13:30';
const themeButtons=$$('.tsw');
function showTheme(){
  const night=document.documentElement.dataset.theme==='night';
  themeButtons.forEach(b=>b.setAttribute('aria-checked',String(night)));
  document.querySelector('meta[name="theme-color"]').content=night?'#0c0d10':'#f6f7f9';
}
themeButtons.forEach(b=>b.onclick=()=>{
  const theme=document.documentElement.dataset.theme==='night'?'light':'night';
  document.documentElement.dataset.theme=theme;
  try{localStorage.setItem('agenda.theme',theme)}catch{}
  showTheme();
});
showTheme();
let auth=null,saved=null,logs=[];
const ic=(n,c='')=>`<svg class="ic ${c}"><use href="#i-${n}"/></svg>`;
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));

let demoLeave=[],leave=[],calMonth='',pickA='',pickB='';
const addDay=d=>new Date(Date.parse(d+'T00:00:00Z')+864e5).toISOString().slice(0,10);
const todayWIB=()=>new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Jakarta'}).format(new Date());
const api=(ep,o={})=>{
  if(auth&&auth.is_local_bypass){
    if(ep==='status'){
      const localEnv=JSON.parse(localStorage.getItem('maganghub_local_settings')||'null')||{
        location:'Karawang',latitude:-6.370891,longitude:107.272352,clock_in_time:'13:30',
        activity_log:'Mempelajari arsitektur sistem IT, konfigurasi database, dan backend endpoint.',
        lesson_learned:'Menguasai pola MVC, integrasi API, dan penanganan null safety.',
        obstacles:'Penyesuaian relasi data pada tabel proses produksi.'
      };
      return Promise.resolve({
        status:true,is_attended:false,db_connected:true,db_message:'Data contoh',
        profile:{name:'Peserta Magang (Demo)',mitra_name:'PT Magang Industri Indonesia',position:'Software Engineer Intern',company_latitude:-6.370891,company_longitude:107.272352},
        preferences:{user_location:localEnv.location,user_latitude:localEnv.latitude,user_longitude:localEnv.longitude,user_clock_in_time:localEnv.clock_in_time,user_activity_log:localEnv.activity_log,user_lesson_learned:localEnv.lesson_learned,user_obstacles:localEnv.obstacles,user_auto_absen:true},
        env:localEnv
      });
    }
    if(ep==='save_settings'){
      try{const body=o.body?JSON.parse(o.body):{};localStorage.setItem('maganghub_local_settings',JSON.stringify(body))}catch(e){}
      return Promise.resolve({status:true,message:'Pengaturan mode lokal tersimpan di browser.'});
    }
    if(ep==='trigger'){
      return Promise.resolve({status:true,message:'Presensi mode lokal berhasil disimulasikan!'});
    }
    if(ep==='logs'){
      return Promise.resolve({status:true,logs:[
        {absen_date:'2026-11-20',created_at:'2026-11-20T13:30:12',status:'SUCCESS',message:'[SUCCESS] Presensi berhasil dikirim'},
        {absen_date:'2026-11-19',created_at:'2026-11-19T13:30:05',status:'SKIPPED',message:'[SKIP] Sudah absen manual hari ini'},
        {absen_date:'2026-11-18',created_at:'2026-11-18T13:30:09',status:'SUCCESS',message:'[SUCCESS] Presensi berhasil dikirim'},
        {absen_date:'2026-11-17',created_at:'2026-11-17T13:30:31',status:'FAILED',message:'[FAILED] Server MagangHub tidak merespons\nPercobaan ulang dijadwalkan pada 13:45 WIB.'}
      ]});
    }
    if(ep==='leave'){
      const b=o.body?JSON.parse(o.body):{};
      if(b.action==='remove')demoLeave=demoLeave.filter(d=>d!==b.date);
      if(b.action==='add')for(let d=b.from;d<=b.to;d=addDay(d))if(!demoLeave.includes(d))demoLeave.push(d);
      return Promise.resolve({status:true,dates:[...demoLeave].sort()});
    }
    if(ep==='daily_logs'){
      return Promise.resolve({status:true,logs:[
        {date:'2026-11-20',state:'SUBMITTED',activity_log:'Mengembangkan antarmuka dashboard dan menyesuaikan endpoint API untuk laporan harian peserta magang.',lesson_learned:'Pola komponen yang dapat dipakai ulang.',obstacles:'Format tanggal berbeda antar layanan.'},
        {date:'2026-11-19',state:'APPROVED',activity_log:'Menguji fungsi auto absen dan membaca log harian untuk memastikan jadwal berjalan sesuai.',lesson_learned:'Cara membaca log cron.',obstacles:'-'},
        {date:'2026-11-18',state:'NEEDS_REVISION',reviewer_notes:'Tambahkan detail pekerjaan yang dikerjakan, minimal 100 karakter.',activity_log:'Belajar struktur proyek.',lesson_learned:'',obstacles:''},
        {date:'2026-11-14',state:'REJECTED',reviewer_notes:'Tanggal ini akhir pekan.',activity_log:'Lembur ringan menyelesaikan dokumentasi.',lesson_learned:'',obstacles:''}
      ]});
    }
    if(ep==='reject_attendance'){
      return Promise.resolve({status:true,message:'Status absensi berhasil diubah menjadi REJECTED (Mode Lokal).'});
    }
    return Promise.resolve({status:true});
  }

  return fetch('/api/'+ep,{...o,headers:{'Content-Type':'application/json','X-Requested-With':'fetch',...o.headers}}).then(async r=>{
    let d=null;try{d=await r.json()}catch(e){}
    if(r.status===401){expire();throw Object.assign(new Error('Sesi berakhir'),{code:401})}
    if(!r.ok)throw Object.assign(new Error(d&&d.message||'Server error ('+r.status+')'),{output:d&&d.output});
    return d});
};

$('#dt').textContent=new Intl.DateTimeFormat('id-ID',{weekday:'long',day:'numeric',month:'long',year:'numeric'}).format(new Date());

let tt;
function toast(m,t){const box=$('#ts'),e=document.createElement('div');e.className='toast';e.dataset.t=t||'';e.setAttribute('role',t==='err'?'alert':'status');
  e.innerHTML=ic(t==='err'?'alert':t==='info'?'bell':'check-circle')+'<span></span><button type="button" class="x" aria-label="Tutup">×</button>';e.querySelector('span').textContent=m;
  const bye=()=>{e.classList.add('out');setTimeout(()=>e.remove(),200)};e.querySelector('.x').onclick=bye;box.prepend(e);while(box.children.length>3)box.lastChild.remove();setTimeout(bye,t==='err'?6000:3500);
  if(navigator.vibrate&&navigator.userActivation&&navigator.userActivation.hasBeenActive)try{navigator.vibrate(t==='err'?[40,60,40]:20)}catch{}}
function busy(b,on,l){if(on){b.dataset.h=b.innerHTML;b.innerHTML=ic('loader','spin')+'<span>'+l+'</span>'}else if(b.dataset.h!==undefined)b.innerHTML=b.dataset.h;b.disabled=on}
function hero(s,t,d){document.body.classList.toggle('busy',s==='');$('#hero').dataset.s=s;$('#ht').textContent=t;$('#hd').textContent=d||''}
const autoTxt=on=>on?'Aktif, '+CRON+' WIB':'Nonaktif';

const dg=$('#dg');
const ask=o=>new Promise(r=>{
  $('#dtt').textContent=o.title;$('#dbd').textContent=o.body||'';$('#dbd').hidden=!o.body;
  $('#dok').textContent=o.ok;const alt=$('#dalt');alt.hidden=!o.alt;alt.textContent=o.alt||'';
  $('#dgi').setAttribute('href','#i-'+(o.icon||'send'));dg.returnValue='';
  dg.addEventListener('close',()=>r(dg.returnValue==='ok'?true:dg.returnValue==='alt'?'alt':false),{once:true});dg.showModal()});
dg.onclick=e=>{if(e.target===dg)dg.close()};

function burst(){const h=$('#hero');for(let i=0;i<24;i++){const s=document.createElement('i');s.className='cf';
  s.style.cssText=`--x:${(Math.random()-.5)*340}px;--y:${-40-Math.random()*150}px;--c:${['#0b63ea','#5c9cff','#fbbf24','#3ddc97'][i%4]};--d:${Math.random()*.2}s`;
  h.append(s);setTimeout(()=>s.remove(),1400)}}

/* Form */
const raw=()=>({location:$('#il').value.trim(),latitude:$('#ia').value.trim().replace(',','.'),longitude:$('#io').value.trim().replace(',','.'),clock_in_time:$('#it').value||'13:30',activity_log:$('#a1').value.trim(),lesson_learned:$('#a2').value.trim(),obstacles:$('#a3').value.trim(),auto_absen:$('#au').checked});
const dirty=()=>saved!==null&&JSON.stringify(raw())!==saved;
function sync(){const d=dirty();$('#sb').disabled=!d;$('#sv').dataset.d=d?1:0}
function updateCounters(){
  const len1=($('#a1').value||'').trim().length,c1=$('#c-a1'),pbx=$('#pb');
  if(pbx){pbx.style.width=Math.min(100,len1)+'%';pbx.parentNode.classList.toggle('ok',len1>=100&&len1<=5000)}
  if(c1){
    if(len1===0){c1.textContent='0/5000 (minimal 100 karakter)';c1.style.color='var(--w)'}
    else if(len1<100){c1.textContent=`${len1}/5000 (kurang ${100-len1} karakter)`;c1.style.color='var(--w)'}
    else if(len1>5000){c1.textContent=`${len1}/5000 (melebihi batas)`;c1.style.color='var(--e)'}
    else{c1.textContent=`${len1}/5000 (memenuhi syarat)`;c1.style.color='var(--g)'}
  }
  const len2=($('#a2').value||'').trim().length,c2=$('#c-a2');
  if(c2){c2.textContent=`${len2}/5000`;c2.style.color=len2>5000?'var(--e)':'var(--mut)'}
  const len3=($('#a3').value||'').trim().length,c3=$('#c-a3');
  if(c3){c3.textContent=`${len3}/5000`;c3.style.color=len3>5000?'var(--e)':'var(--mut)'}
}
function data(){
  const r=raw(),a=+r.latitude,o=+r.longitude,[h,m]=r.clock_in_time.split(':').map(Number);let e='';
  if(!r.location)e='Isi nama lokasi presensi.';
  else if(r.latitude===''||r.longitude===''||!isFinite(a)||!isFinite(o)||Math.abs(a)>90||Math.abs(o)>180)e='Koordinat tidak valid. Latitude -90 sampai 90, longitude -180 sampai 180.';
  else if(h<7||h>23||m<0||m>59)e='Jam absen bot harus antara 07:00 dan 23:59 WIB.';
  else if(r.activity_log&&r.activity_log.length<100)e=`Aktivitas hari ini minimal 100 karakter (saat ini ${r.activity_log.length} karakter).`;
  else if(r.activity_log&&r.activity_log.length>5000)e='Aktivitas hari ini maksimal 5000 karakter.';
  if(e){const bad=['#il','#ia','#io'].find(s=>chk(s));if(bad){$(bad).focus();$(bad).scrollIntoView({block:'center',behavior:'smooth'})}else if(/Aktivitas/.test(e)){$('#a1').focus()}toast(e,'err');return null}
  return{...r,latitude:a,longitude:o}}
function setFields(v){
  $('#il').value=v.location;$('#ia').value=v.latitude;$('#io').value=v.longitude;setT(v.clock_in_time||'13:30');$('#a1').value=v.activity_log;$('#a2').value=v.lesson_learned;$('#a3').value=v.obstacles;$('#au').checked=v.auto_absen;
}
function fill(v){setFields(v);saved=JSON.stringify(raw());sync();updateCounters();['#il','#ia','#io'].forEach(s=>chk(s,true))}
/* Draf otomatis di perangkat */
const dkey=()=>'agenda.draft.'+(auth&&auth.username||'demo');
let dt;const saveDraft=()=>{clearTimeout(dt);dt=setTimeout(()=>{try{if(dirty()){localStorage.setItem(dkey(),JSON.stringify(raw()));const t=$('#svt');if(t)t.textContent='Draf tersimpan di perangkat'}else localStorage.removeItem(dkey())}catch{}},400)};
const clearDraft=()=>{clearTimeout(dt);try{localStorage.removeItem(dkey())}catch{}};
function restoreDraft(){try{const d=JSON.parse(localStorage.getItem(dkey())||'null');if(!d||JSON.stringify(d)===saved)return;setFields({...d,auto_absen:d.auto_absen!==false});sync();updateCounters();$('#svt').textContent='Draf dipulihkan, belum disimpan';nextRun();toast('Draf yang belum disimpan dipulihkan.','info')}catch{}}
/* Validasi per kolom */
const FE={'#il':v=>v?'':'Isi nama lokasi.','#ia':v=>v===''?'Isi latitude.':!isFinite(+v)?'Latitude harus angka.':Math.abs(+v)>90?'Latitude -90 sampai 90.':'','#io':v=>v===''?'Isi longitude.':!isFinite(+v)?'Longitude harus angka.':Math.abs(+v)>180?'Longitude -180 sampai 180.':''};
function chk(s,quiet){const i=$(s),m=FE[s](i.value.trim().replace(',','.'));const e=$('#e-'+i.id);e.textContent=quiet?'':m;if(m&&!quiet)i.setAttribute('aria-invalid','true');else i.removeAttribute('aria-invalid');return m}
['#il','#ia','#io'].forEach(s=>{$(s).addEventListener('blur',()=>chk(s));$(s).addEventListener('input',()=>{if($(s).getAttribute('aria-invalid'))chk(s)})});
$('#fs').addEventListener('input',()=>{saveDraft();nextRun()});
$('#sd').onclick=async()=>{if(!dirty())return;if(!await ask({title:'Batalkan perubahan?',body:'Isian kembali ke versi yang terakhir disimpan.',ok:'Batalkan',icon:'refresh'}))return;fill(JSON.parse(saved));clearDraft();$('#svt').textContent='Perubahan belum disimpan';nextRun()};
/* Isi cepat aktivitas */
const TPL={dev:'Mengembangkan dan menyempurnakan fitur aplikasi sesuai arahan mentor, mencakup analisis kebutuhan, penulisan kode, serta pengecekan hasil agar berjalan dengan baik.',test:'Melakukan pengujian fungsionalitas aplikasi, mencatat temuan bug, memperbaiki kesalahan yang ditemukan, lalu menguji ulang agar hasilnya sesuai harapan.',doc:'Menyusun dokumentasi pekerjaan, merapikan catatan teknis, dan mengikuti diskusi bersama tim untuk membahas progres serta rencana tugas berikutnya.'};
const addAct=t=>{const a=$('#a1');a.value=a.value.trim()?a.value.trim()+'\n'+t:t;a.dispatchEvent(new Event('input',{bubbles:true}));a.focus()};
document.querySelectorAll('.tpl [data-t]').forEach(b=>b.onclick=()=>addAct(TPL[b.dataset.t]));
$('#tpl-last').onclick=async()=>{const b=$('#tpl-last');b.disabled=true;try{const r=await api('daily_logs'),l=(r&&r.logs||[]).find(x=>x.activity_log);if(!l)toast('Belum ada logbook untuk dipakai.','info');else{$('#a1').value=l.activity_log;$('#a1').dispatchEvent(new Event('input',{bubbles:true}));toast('Aktivitas dari logbook '+l.date+' dipakai.')}}catch(e){if(e.code!==401)toast('Logbook belum bisa dimuat.','err')}b.disabled=false};
/* Absen berikutnya */
let attended=false;
function nextRun(){
  const el=$('#vn');if(!el)return;
  if(!$('#au').checked){el.textContent='Tidak dijadwalkan (absen otomatis nonaktif)';return}
  const t=$('#it').value||'13:30',f=new Intl.DateTimeFormat('en-CA',{timeZone:'Asia/Jakarta',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hour12:false}),p=Object.fromEntries(f.formatToParts(new Date()).map(x=>[x.type,x.value]));
  let d=new Date(Date.UTC(+p.year,+p.month-1,+p.day)),days=0;const nowM=(+p.hour%24)*60+ +p.minute,[h,m]=t.split(':').map(Number);
  if(attended||nowM>=h*60+m)d.setUTCDate(d.getUTCDate()+(days=1));
  while([0,6].includes(d.getUTCDay())||leave.includes(d.toISOString().slice(0,10))){d.setUTCDate(d.getUTCDate()+1);days++}
  const lbl=days===0?'Hari ini':days===1?'Besok':d.toLocaleDateString('id-ID',{weekday:'long',day:'numeric',month:'short',timeZone:'UTC'});
  el.textContent=lbl+', '+t+' WIB';
}
$('#fs').addEventListener('change',nextRun);
/* Keyboard HP: sembunyikan navigasi bawah saat mengetik */
document.addEventListener('focusin',e=>{if(e.target.matches('input:not([type=checkbox]),textarea'))document.body.classList.add('kb')});
document.addEventListener('focusout',()=>setTimeout(()=>{if(!document.activeElement||!document.activeElement.matches('input:not([type=checkbox]),textarea'))document.body.classList.remove('kb')},100));
$('#fs').addEventListener('input',()=>{sync();updateCounters()});
$('#fs').addEventListener('change',()=>{sync();updateCounters()});

/* Akun dan sesi */
$('#lu').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();$('#lp').focus()}});
['#lu','#lp'].forEach(s=>$(s).addEventListener('input',()=>setErr('')));
$('#lp').addEventListener('keyup',e=>{if(e.getModifierState)$('#caps').hidden=!e.getModifierState('CapsLock')});
function pills(){const b=$('#pills');b.innerHTML='';try{JSON.parse(localStorage.getItem(SK)||'[]').forEach(u=>{const p=document.createElement('button');p.type='button';p.className='pill';p.textContent=u;p.onclick=()=>{$('#lu').value=u;$('#lp').focus()};b.append(p)})}catch(e){}}
function setErr(m){const b=$('#le');b.textContent='';if(m){b.insertAdjacentHTML('beforeend',ic('alert'));b.append(Object.assign(document.createElement('span'),{textContent:m}))}}
$('#pw').onclick=e=>{const p=$('#lp'),s=p.type==='password';p.type=s?'text':'password';$('#pwi').setAttribute('href',s?'#i-eyeoff':'#i-eye');e.currentTarget.setAttribute('aria-label',s?'Sembunyikan kata sandi':'Tampilkan kata sandi')};
function prof(p){
  if(!p)return;const n=p.name||auth&&auth.username||'',a=$('#av');
  if(n){$('#nm').textContent=n;a.title=n}
  if(p.photo_url){a.textContent='';const i=new Image();i.src=p.photo_url;i.alt=n;i.referrerPolicy='no-referrer';i.onerror=()=>{i.remove();a.textContent=(n||'?')[0].toUpperCase()};a.append(i)}
  else if(n)a.textContent=n[0].toUpperCase();
  if(p.company_latitude&&p.company_longitude){
    const bo=$('#btn-office');
    if(bo){
      bo.style.display='inline-flex';
      bo.title=`Gunakan koordinat resmi kantor (${p.company_latitude}, ${p.company_longitude})`;
      bo.onclick=()=>{
        $('#il').value=p.mitra_name||'Kantor Magang';
        $('#ia').value=(+p.company_latitude).toFixed(6);
        $('#io').value=(+p.company_longitude).toFixed(6);
        sync();
        toast('Koordinat kantor resmi diterapkan.');
      };
    }
  }
  if(p.phone){
    const bw=$('#btn-wa-fill-profile');
    if(bw){
      bw.style.display='inline-flex';
      bw.title=`Gunakan nomor profil (${p.phone})`;
      bw.onclick=()=>{
        if(wn){wn.value=p.phone;sync();toast('Nomor WhatsApp diisi dari profil Kemnaker.')}
      };
    }
  }
}
function dash(u,p){hero('','Memeriksa status…','');$('#ph').innerHTML=skel(3);$('#vl').hidden=true;$('#vd').hidden=false;$('#nm').textContent=u;$('#av').textContent=(u||'?')[0].toUpperCase();prof(p);status();requestAnimationFrame(reveal);setTimeout(()=>{try{if(!localStorage.getItem('agenda.tour'))window.startTour()}catch{}},1200)}
function login(m){$('#vd').hidden=true;$('#vl').hidden=false;setErr(m);$('#lp').value='';pills();if (!matchMedia('(max-width: 640px)').matches) $('#lu').focus()}
function clear(){$('#um').hidden=true;$('#av').setAttribute('aria-expanded','false');if(auth)localStorage.removeItem('agenda.last.'+auth.username);auth=null;calMonth=pickA=pickB='';showLeave([]);localStorage.removeItem(AK);sessionStorage.removeItem(AK);$('#fs').reset();saved=null;logs=[];hero('','Memeriksa status…','');$('#av').textContent='?';$('#nm').textContent='';$('#sv').dataset.d=0;const b=$('#run');if(b){b.disabled=false;b.innerHTML=ic('send')+'<span>Absen sekarang</span>';b.title=''}}
function expire(){clear();login('Sesi berakhir. Silakan masuk kembali.')}

$('#fl').addEventListener('submit',e=>{
  e.preventDefault();
  const b=$('#bl'),username=$('#lu').value.trim(),password=$('#lp').value;
  if(!username){setErr('Isi email atau username.');$('#lu').focus();return}
  if(!password){setErr('Isi kata sandi.');$('#lp').focus();return}
  if(!navigator.onLine){setErr('Tidak ada koneksi internet.');return}
  setErr('');busy(b,true,'Menghubungkan ke SIAPkerja…');
  fetch('/api/login',{method:'POST',headers:{'Content-Type':'application/json','X-Requested-With':'fetch'},body:JSON.stringify({username,password,remember:$('#rm').checked})}).then(r=>r.json()).then(res=>{
    if(!res.status){setErr(res.message||'Login gagal. Periksa email dan kata sandi.');return}
    // Server PHP memakai cookie sesi, jadi kata sandi tidak disimpan di browser.
    auth={username};
    $('#lp').value='';
    try{const l=JSON.parse(localStorage.getItem(SK)||'[]').filter(u=>u!==username);l.unshift(username);localStorage.setItem(SK,JSON.stringify(l.slice(0,5)))}catch(x){}
    if($('#rm').checked)localStorage.setItem(AK,JSON.stringify(auth));else{sessionStorage.setItem(AK,JSON.stringify(auth));localStorage.removeItem(AK)}
    dash(username,res.profile);
  }).catch(()=>{
    setErr('Tidak bisa terhubung ke server login. Coba lagi atau pilih Lihat demo tanpa akun.');
  }).finally(()=>busy(b,false))});

const btnBypass=$('#btn-bypass');
if(btnBypass){
  btnBypass.onclick=()=>{
    const mockUser={username:'peserta.lokal@maganghub.id',is_local_bypass:true};
    const mockProf={
      name:'Peserta Magang (Demo)',
      mitra_name:'PT Magang Industri Indonesia',
      position:'Software Engineer Intern',
      mentor_name:'Mentor Lapangan IT',
      company_address:'Kawasan Industri KIIC, Karawang',
      company_latitude:-6.370891,
      company_longitude:107.272352,
      internship_start_date:'2026-10-21',
      internship_end_date:'2027-04-20'
    };
    auth=mockUser;

    dash('Pratinjau · Data contoh',mockProf);
    toast('Mode demo aktif. Absensi hanya disimulasikan.');
  };
}

$('#out').onclick=async()=>{
  if(dirty()){
    const c=await ask({title:'Ada perubahan belum disimpan',body:'Simpan dulu sebelum keluar, atau keluar tanpa menyimpan.',ok:'Simpan & keluar',alt:'Keluar tanpa simpan',icon:'logout'});
    if(!c)return;
    if(c===true){const d=data();if(!d)return;try{await api('save_settings',{method:'POST',body:JSON.stringify(d)})}catch(e){if(e.code!==401){toast('Gagal menyimpan. Perubahan belum disimpan.','err');return}}}
    clearDraft();
  }
  if(auth&&!auth.is_local_bypass){try{await api('logout',{method:'POST',body:'{}'})}catch(e){if(e.code!==401){toast('Gagal keluar. Coba lagi.','err');return}}}
  clear();login();toast('Anda sudah keluar.')};

/* Menu akun, privasi, hapus akun */
const um=$('#um'),av=$('#av'),pv=$('#pv');
const menu=on=>{um.hidden=!on;av.setAttribute('aria-expanded',String(on))};
av.onclick=()=>menu(um.hidden);
document.addEventListener('click',e=>{if(!um.hidden&&!e.target.closest('.um'))menu(false)});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!um.hidden){menu(false);av.focus()}});
$$('.pv-open').forEach(b=>b.onclick=()=>{menu(false);pv.showModal()});
pv.onclick=e=>{if(e.target===pv)pv.close()};
$('#del').onclick=async()=>{
  menu(false);
  if(!await ask({title:'Hapus akun & data?',body:'Kata sandi tersimpan, pengaturan, jadwal otomatis, tanggal jeda, dan riwayat di Auto Absen dihapus permanen. Data di MagangHub tidak berubah.',ok:'Hapus permanen',icon:'alert'}))return;
  const demo=!!(auth&&auth.is_local_bypass),name=auth&&auth.username;
  if(!demo){
    try{await api('delete_account',{method:'POST',body:'{}'})}catch(e){if(e.code!==401)toast('Gagal menghapus akun. Data belum dihapus.','err');return}
    clearDraft();
    try{localStorage.setItem(SK,JSON.stringify(JSON.parse(localStorage.getItem(SK)||'[]').filter(u=>u!==name)))}catch{}
  }
  clear();login();toast(demo?'Mode demo: tidak ada data yang dihapus.':'Akun dan data Anda sudah dihapus.')};

/* Jeda: tanggal yang dilewati bot (izin, cuti, sakit) */
function showLeave(dates){
  leave=dates||[];
  const box=$('#lv-list');
  box.textContent='';
  leave.forEach(d=>{
    const b=document.createElement('button');b.type='button';b.className='chip';
    b.textContent=new Date(d+'T00:00:00Z').toLocaleDateString('id-ID',{weekday:'short',day:'numeric',month:'short',timeZone:'UTC'})+' ×';
    b.setAttribute('aria-label','Hapus jeda '+fmtDay(d,{weekday:'long',day:'numeric',month:'long'}));
    b.onclick=()=>removeLeave(d,b);
    box.append(b)});
  drawCal();
  nextRun();
}
function loadLeave(){const account=auth;api('leave').then(r=>{if(auth===account)showLeave(r.dates)}).catch(e=>{if(e.code!==401&&auth===account)toast('Daftar jeda absen belum bisa dimuat.','err')})}
async function sendLeave(body,ok,b){
  b.disabled=true;
  try{const r=await api('leave',{method:'POST',body:JSON.stringify(body)});b.disabled=false;if(body.action==='add')pickA=pickB='';showLeave(r.dates);toast(ok)}
  catch(e){b.disabled=false;if(e.code!==401)toast(e.message||'Gagal menyimpan jeda absen.','err')}
}
async function removeLeave(d,b){
  const extra=d===todayWIB()?' Kalau jam bot hari ini sudah lewat, pakai tombol Absen sekarang.':'';
  if(await ask({title:'Aktifkan absen lagi?',body:`Bot akan kembali mengirim presensi pada ${fmtDay(d,{weekday:'long',day:'numeric',month:'long'})}.${extra}`,ok:'Aktifkan',icon:'repeat'}))sendLeave({action:'remove',date:d},'Jeda dihapus.',b);
}
/* Kalender jeda: ketuk tanggal mulai, lalu (opsional) tanggal akhir */
const fmtDay=(d,o)=>new Date(d+'T00:00:00Z').toLocaleDateString('id-ID',{...o,timeZone:'UTC'});
const plusDays=(d,n)=>new Date(Date.parse(d+'T00:00:00Z')+n*864e5).toISOString().slice(0,10);
function drawCal(){
  const today=todayWIB(),max=plusDays(today,180),end=pickB||pickA;
  if(!calMonth)calMonth=today.slice(0,7);
  const first=new Date(calMonth+'-01T00:00:00Z'),count=new Date(Date.UTC(first.getUTCFullYear(),first.getUTCMonth()+1,0)).getUTCDate();
  let h='<span></span>'.repeat((first.getUTCDay()+6)%7);
  for(let n=1;n<=count;n++){
    const d=calMonth+'-'+String(n).padStart(2,'0'),wd=(first.getUTCDay()+n-1)%7,isLeave=leave.includes(d),picked=!!pickA&&d>=pickA&&d<=end;
    const cls=[wd===0||wd===6?'we':'',d===today?'today':'',isLeave?'leave':'',picked?'in':'',d===pickA?'a':'',d===end?'b':''].filter(Boolean).join(' ');
    h+=`<button type="button" data-d="${d}" class="${cls}" aria-pressed="${picked}" aria-label="${fmtDay(d,{weekday:'long',day:'numeric',month:'long'})}${isLeave?', dijeda':''}"${d<today||d>max?' disabled':''}><span>${n}</span></button>`;
  }
  $('#cal-g').innerHTML=h;
  $('#cal-title').textContent=fmtDay(calMonth+'-01',{month:'long',year:'numeric'});
  $('#cal-prev').disabled=calMonth<=today.slice(0,7);
  $('#cal-next').disabled=calMonth>=max.slice(0,7);
  const add=$('#lv-add'),short={day:'numeric',month:'short'};
  add.disabled=!pickA;
  add.textContent=!pickA?'Pilih tanggal di kalender':end===pickA?'Jangan absen pada '+fmtDay(pickA,short):`Jangan absen ${fmtDay(pickA,short)} – ${fmtDay(end,short)} (${(Date.parse(end)-Date.parse(pickA))/864e5+1} hari)`;
}
function moveMonth(step){const d=new Date(calMonth+'-01T00:00:00Z');d.setUTCMonth(d.getUTCMonth()+step);calMonth=d.toISOString().slice(0,7);drawCal()}
$('#cal-prev').onclick=()=>moveMonth(-1);
$('#cal-next').onclick=()=>moveMonth(1);
$('#cal-g').addEventListener('click',e=>{
  const b=e.target.closest('button');if(!b||b.disabled)return;const d=b.dataset.d;
  if(pickA&&!pickB&&d===pickA)pickA='';
  else if(!pickA||pickB||d<pickA){pickA=d;pickB=''}
  else if(d>plusDays(pickA,30))toast('Maksimal 31 hari sekali tambah.','info');
  else pickB=d;
  drawCal();$(`#cal-g [data-d="${d}"]`).focus({preventScroll:true});
});
$('#lv-add').onclick=e=>{if(pickA)sendLeave({action:'add',from:pickA,to:pickB||pickA},'Tersimpan. Bot tidak akan absen pada tanggal itu.',e.currentTarget)};
drawCal();

/* Status, level, riwayat */
function status(){
  loadLogs();
  loadLeave();
  const account=auth;
  const cacheKey='agenda.last.'+account.username;
  return api('status').then(res=>{if(auth!==account)return;try{localStorage.setItem(cacheKey,JSON.stringify(res))}catch{}return renderStatus(res,false)}).catch(err=>{
    if(auth!==account||err.code===401)return;
    let c=null;try{c=JSON.parse(localStorage.getItem(cacheKey)||'null')}catch{}
    if(c&&!c.need_login&&!(auth&&auth.is_local_bypass)){renderStatus(c,true);return}
    const off=!navigator.onLine;hero('err',off?'Tidak ada koneksi internet':'Gagal terhubung ke server',off?'Sambungkan perangkat ke internet, lalu coba lagi.':'Server MagangHub atau API sedang bermasalah. Coba lagi beberapa saat.');})}
function renderStatus(res,offline){
    if(res.need_login){expire();return}
    $('#db').dataset.s=res.db_connected?'ok':'off';
    $('#dbt').textContent=res.db_connected?'Database terhubung':'Database belum terhubung'+(res.db_message?': '+res.db_message:'');

    CRON=(res.preferences||{}).user_clock_in_time||'13:30';
    const autoOn=(res.preferences||{}).user_auto_absen!==false;
    const bRun=$('#run');
    if(res.is_attended){
      hero('ok','Sudah absen hari ini','Presensi hari ini sudah tercatat. Sampai jumpa besok.');
      if(bRun){bRun.disabled=true;$('#runbox').hidden=true}
    }else{
      hero('warn','Belum absen hari ini',autoOn?'Absen otomatis berjalan pukul '+CRON+' WIB, atau kirim sekarang.':'Absen otomatis nonaktif. Kirim sekarang atau aktifkan di Pengaturan.');
      if(bRun){bRun.disabled=false;$('#runbox').hidden=false;bRun.innerHTML=ic('send')+'<span>Absen sekarang</span>'}
    }
    prof(res.profile);
    const p=res.preferences||{},env=res.env||{},pick=(a,b,c)=>a!=null?a:(b!=null&&b!==''?b:c);
    const v={location:p.user_location||env.location||DEF.location,latitude:pick(p.user_latitude,env.latitude,DEF.latitude),longitude:pick(p.user_longitude,env.longitude,DEF.longitude),clock_in_time:p.user_clock_in_time||p.clock_in_time||'13:30',activity_log:p.user_activity_log||env.activity_log||'',lesson_learned:p.user_lesson_learned||env.lesson_learned||'',obstacles:p.user_obstacles||env.obstacles||'',auto_absen:pick(p.user_auto_absen,env.auto_absen,true)!==false,};
    $('#vlc').textContent=v.location;$('#va').textContent=autoTxt(v.auto_absen);
    if(saved===null||!dirty()){fill(v);restoreDraft()}
    attended=!!res.is_attended;nextRun();
    if(offline){hero('warn','Mode offline','Menampilkan data terakhir. Perubahan belum bisa dikirim.');$('#runbox').hidden=true;return}
    return;
}
const skel=n=>'<div class="list">'+Array.from({length:n},()=>'<div class="sk-row"><span class="sk"></span><div><span class="sk"></span><span class="sk"></span></div></div>').join('')+'</div>';
$('#retry').onclick=()=>{hero('','Memeriksa status…','');$('#ph').innerHTML=skel(3);status()};
const net=()=>{$('#net').hidden=navigator.onLine};addEventListener('offline',()=>{net();toast('Koneksi terputus.','err')});addEventListener('online',()=>{net();toast('Kembali online.','info');if(!$('#vd').hidden)status()});net();
let lastSeen=Date.now();document.addEventListener('visibilitychange',()=>{if(document.visibilityState==='visible'&&!$('#vd').hidden&&Date.now()-lastSeen>60000)status();lastSeen=Date.now()});

let kemLogs=[],curTab='bot';
const swTab=t=>{
  curTab=t;
  $('#tab-bot').setAttribute('aria-selected',String(t==='bot'));$('#tab-k-logs').setAttribute('aria-selected',String(t==='k-logs'));
  $('#tab-bot').classList.toggle('on',t==='bot');
  $('#tab-k-logs').classList.toggle('on',t==='k-logs');
  $('#ph').hidden=t!=='bot';
  $('#pk-logs').hidden=t!=='k-logs';
  if(t==='bot')loadLogs();
  if(t==='k-logs'&&!kemLogs.length)loadKemLogs();
};
$('#tab-bot').onclick=()=>swTab('bot');
$('#tab-k-logs').onclick=()=>swTab('k-logs');

let latestLogRequest=0;
async function loadLogs(){
  const account=auth;
  const request=++latestLogRequest;
  try{
    const result=await api('logs');
    if(auth!==account || request!==latestLogRequest)return;
    if(!result?.status || !Array.isArray(result.logs))throw new Error('Respons riwayat tidak valid');
    logs=result.logs;
  }catch(e){
    if(auth!==account || request!==latestLogRequest || e.code===401)return;
    $('#ph').innerHTML='<div class="empty"><b>Riwayat gagal dimuat</b><small>Tekan muat ulang untuk mencoba lagi.</small></div>';
    return;
  }
  const statusLabel={SUCCESS:'Berhasil',SKIPPED:'Dilewati',SKIP:'Dilewati',FAILED:'Gagal',ok:'Berhasil',w:'Dilewati',e:'Gagal'};
  const ph=$('#ph');
  if(!logs.length){
    ph.innerHTML=`<div class="empty">${ic('send')}<div><b>Belum ada riwayat eksekusi</b></div><small>Hasil absen otomatis akan muncul di sini setelah cron ${CRON} WIB berjalan atau Anda menekan Absen sekarang.</small></div>`;
  } else {
    const kind=l=>{const m=l.message||'';const sk=l.status==='SKIPPED'||l.status==='SKIP'||/\[skip\]|dilewati|sudah absen|absen dilewati|hari libur|akhir pekan/i.test(m);return !sk&&(l.status==='SUCCESS'||/berhasil|sukses|success/i.test(m))?'ok':sk?'w':'e'};
    const cnt={ok:0,w:0,e:0};logs.forEach(l=>cnt[kind(l)]++);
    const botStats=`<div class="sum"><span class="ok"><b>${cnt.ok}</b> berhasil</span><span class="w"><b>${cnt.w}</b> dilewati</span><span class="e"><b>${cnt.e}</b> gagal</span></div>`;
    ph.innerHTML=botStats+'<div class="list">'+logs.map((l,i)=>{
      const m=l.message||'';
      const isSkip=l.status==='SKIPPED'||l.status==='SKIP'||/\[skip\]|dilewati|sudah absen|absen dilewati|hari libur|akhir pekan/i.test(m);
      const isOk=!isSkip&&(l.status==='SUCCESS'||/berhasil|sukses|success/i.test(m));
      const c=isOk?'ok':isSkip?'w':'e';
      const icon=isOk?'check-circle':isSkip?'skip':'alert';
      const ts=String(l.created_at||l.absen_date||l.date||'').replace('T',' ').slice(0,16);
      const rawTitle=(m.split('\n').filter(Boolean)[0])||'Eksekusi selesai';
      const cleanTitle=rawTitle.replace(/^\[(OK|SKIP|SKIPPED|SUCCESS|FAILED|FAIL|ERROR|ERR|WARN|INFO)\]\s*/i,'').replace(/\s*\(\d{4}-\d{2}-\d{2}\)/,'').replace(/^Absen \d{4}-\d{2}-\d{2} /,'Absen ').replace(/\.$/,'');
      const isLast=i===logs.length-1;
      const dp=parseLogDateParts(ts.slice(0,10)),hm=ts.slice(11,16);
      return `<div class="bot-item"><div class="lb-date-box${dp.isWeekend?' is-weekend':''}"><span class="lb-date-day">${dp.day}</span><span class="lb-date-mon">${dp.mon}</span></div><div class="bot-content"><div class="bot-top"><span class="bot-title" title="${esc(m)}">${esc(cleanTitle)}</span><span class="k-badge ${c}">${statusLabel[l.status]||statusLabel[c]}</span></div><span class="bot-time">${ic(icon)}${hm?esc(hm)+' WIB':esc(ts)||'\u2014'}</span>${m.includes('\n')?'<div class="bot-detail">'+esc(m.split('\n').slice(1).join('\n'))+'</div>':''}</div></div>`;
    }).join('')+'</div>';
  }
}

function parseLogDateParts(dStr){
  if(!dStr)return{day:'—',mon:'',full:dStr||'',raw:dStr||'',isWeekend:false};
  try{
    const d=new Date(dStr+'T00:00:00');
    if(isNaN(d))return{day:'—',mon:'',full:dStr,raw:dStr,isWeekend:false};
    const dow=d.getDay();
    return{day:String(d.getDate()).padStart(2,'0'),mon:['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agt','Sep','Okt','Nov','Des'][d.getMonth()],full:d.toLocaleDateString('id-ID',{weekday:'long',day:'numeric',month:'long',year:'numeric'}),raw:dStr,isWeekend:dow===0||dow===6};
  }catch(e){
    return{day:'—',mon:'',full:dStr,raw:dStr,isWeekend:false};
  }
}

async function loadKemLogs(){
  const bx=$('#pk-logs');
  bx.innerHTML=skel(4);
  try{
    const r=await api('daily_logs');
    kemLogs=r&&r.logs||[];
    if(!kemLogs.length){
      bx.innerHTML=`<div class="empty">${ic('note')}<div><b>Belum ada logbook resmi</b></div><small>Data logbook harian dari Kemnaker akan tampil di sini.</small></div>`;
      return;
    }
    const totalApproved=kemLogs.filter(l=>(l.state||l.approval_status||'').toUpperCase()==='APPROVED').length;
    const totalSubmitted=kemLogs.filter(l=>!['APPROVED','REJECTED'].includes((l.state||l.approval_status||'').toUpperCase())).length;
    const totalRejected=kemLogs.filter(l=>(l.state||l.approval_status||'').toUpperCase()==='REJECTED').length;
    bx.innerHTML=`<div class="chips" role="group" aria-label="Filter status"><button type="button" class="chip on" data-f="">Semua <b>${kemLogs.length}</b></button><button type="button" class="chip" data-f="ok">Disetujui <b>${totalApproved}</b></button><button type="button" class="chip" data-f="rev">Review <b>${totalSubmitted}</b></button><button type="button" class="chip" data-f="e">Ditolak <b>${totalRejected}</b></button></div><div class="list" id="lb-cards-container"></div>`;
    const cc=bx.querySelector('#lb-cards-container');
    cc.innerHTML=kemLogs.map((l,i)=>{
      const rawState=(l.state||l.approval_status||'SUBMITTED').toUpperCase();
      const isOk=rawState==='APPROVED';
      const isRej=rawState==='REJECTED';
      const isRev=rawState==='NEEDS_REVISION'||rawState==='REVISION_SUBMITTED';
      const bCls=isOk?'ok':isRej?'e':isRev?'w':'sub';
      const bTxt=isOk?'Disetujui':isRej?'Ditolak':isRev?'Perlu revisi':'Menunggu review';
      const cardCls=isOk?'is-approved':isRej?'is-rejected':isRev?'is-revision':'is-submitted';
      const dp=parseLogDateParts(l.date);
      const ra=l.reviewer_notes?`<div class="lb-reviewer-alert">${ic('alert')}<div><b>Catatan mentor:</b> ${esc(l.reviewer_notes)}</div></div>`:'';
      const flds=[
        ra,
        l.activity_log?`<div class="lb-field"><div class="lb-field-label">${ic('check','')} Aktivitas harian</div><div class="lb-field-text">${esc(l.activity_log)}</div></div>`:'',
        l.lesson_learned?`<div class="lb-field"><div class="lb-field-label">${ic('note','')} Yang dipelajari</div><div class="lb-field-text" style="color:var(--mut)">${esc(l.lesson_learned)}</div></div>`:'',
        l.obstacles?`<div class="lb-field"><div class="lb-field-label">${ic('alert','')} Kendala</div><div class="lb-field-text" style="color:var(--mut)">${esc(l.obstacles)}</div></div>`:''
      ].filter(Boolean).join('');
      return `<div class="lb-item ${cardCls}" data-idx="${i}" data-st="${isOk?'ok':isRej?'e':'rev'}">
        <div class="lb-header">
          <div class="lb-date-box ${dp.isWeekend?'is-weekend':''}">
            <span class="lb-date-day">${dp.day}</span>
            <span class="lb-date-mon">${dp.mon}</span>
          </div>
          <div class="lb-header-info">
            <div class="lb-meta">
              <span class="lb-date-full">${esc(dp.full)}</span>
              <span class="k-badge ${bCls}">${esc(bTxt)}</span>
              ${dp.isWeekend?'<span class="lb-tag-weekend">Akhir pekan</span>':''}
            </div>
            <div class="lb-snippet">${esc(l.activity_log||'Belum ada catatan aktivitas.')}</div>
          </div>
          <svg class="lb-chevron ic"><use href="#i-chevron-down"/></svg>
        </div>
        <div class="lb-body">
          ${flds}
          <div class="lb-actions">
            <button type="button" class="btn lb-copy-all" data-idx="${i}">${ic('copy','')}<span>Salin</span></button>
            <button type="button" class="btn gho lb-use-btn" data-use="${i}">${ic('note','')}<span>Pakai di form</span></button>
          </div>
        </div>
      </div>`;
    }).join('');
    bx.querySelectorAll('.chip').forEach(b=>b.addEventListener('click',()=>{
      const f=b.dataset.f;
      bx.querySelectorAll('.chip').forEach(x=>x.classList.toggle('on',x===b));
      cc.querySelectorAll('.lb-item').forEach(c=>{c.hidden=!!f&&c.dataset.st!==f});
    }));

    cc.querySelectorAll('.lb-item').forEach(card=>{
      card.querySelector('.lb-header').addEventListener('click',e=>{
        if(e.target.closest('button'))return;
        const isOpen=card.classList.contains('open');
        cc.querySelectorAll('.lb-item.open').forEach(c=>c.classList.remove('open'));
        if(!isOpen)card.classList.add('open');
      });
    });
    cc.querySelectorAll('button[data-idx]').forEach(b=>{
      b.addEventListener('click',e=>{
        e.stopPropagation();
        const item=kemLogs[+b.dataset.idx];if(!item)return;
        const txt=`Logbook ${item.date||''}\n\nAktivitas:\n${item.activity_log||'-'}\n\nYang Dipelajari:\n${item.lesson_learned||'-'}\n\nKendala:\n${item.obstacles||'-'}`;
        navigator.clipboard.writeText(txt).then(()=>toast('Laporan disalin ke clipboard!')).catch(()=>toast('Gagal menyalin.','err'));
      });
    });
    cc.querySelectorAll('button[data-use]').forEach(b=>{
      b.addEventListener('click',e=>{
        e.stopPropagation();
        const item=kemLogs[+b.dataset.use];if(!item)return;
        $('#a1').value=item.activity_log||'';$('#a2').value=item.lesson_learned||'';$('#a3').value=item.obstacles||'';
        sync();updateCounters();toast('Catatan harian disalin ke form!');
        const el=document.getElementById('set');if(el)el.scrollIntoView({behavior:'smooth'});
      });
    });
  }catch(err){
    bx.innerHTML=`<div class="empty"><div>Gagal memuat logbook</div></div>`;
  }
}

$('#rf').onclick=()=>{const b=$('#rf');b.disabled=true;b.classList.add('ld');status().finally(()=>{b.disabled=false;b.classList.remove('ld');toast('Status diperbarui')})};
$('#rl').onclick=()=>{if(curTab==='k-logs')return loadKemLogs();return loadLogs()};

/* GPS */
$('#gps').onclick=()=>{
  if(!navigator.geolocation)return toast('Browser tidak mendukung geolokasi.','err');
  const b=$('#gps');busy(b,true,'Mencari…');
  navigator.geolocation.getCurrentPosition(p=>{
    $('#il').value=$('#il').value.trim()||'Lokasi saya';$('#ia').value=p.coords.latitude.toFixed(6);$('#io').value=p.coords.longitude.toFixed(6);
    sync();toast('Koordinat terdeteksi. Jangan lupa simpan.');busy(b,false)
  },e=>{busy(b,false);toast({1:'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini.',2:'Posisi tidak tersedia. Coba lagi dengan sinyal lebih baik.',3:'Waktu pencarian GPS habis.'}[e.code]||'Gagal mendeteksi lokasi.','err')},{enableHighAccuracy:true,timeout:10000})};

const btnWaTest=null;

/* Simpan, absen, simulasi */
$('#fs').addEventListener('submit',e=>{
  e.preventDefault();const d=data();if(!d)return;const b=$('#sb');busy(b,true,'Menyimpan…');
  api('save_settings',{method:'POST',body:JSON.stringify(d)}).then(r=>{saved=JSON.stringify(raw());clearDraft();$('#svt').textContent='Perubahan belum disimpan';nextRun();$('#vlc').textContent=d.location;$('#va').textContent=autoTxt(d.auto_absen);toast(r&&r.message||'Pengaturan tersimpan.')})
    .catch(err=>{if(err.code!==401)toast((err&&err.message)||'Gagal menyimpan. Coba lagi.','err')}).finally(()=>{busy(b,false);sync()})});

$('#run').onclick=async()=>{
  if($('#run').disabled)return;
  const d=data();if(!d)return;
  const paused=leave.includes(todayWIB()),info=`Lokasi: ${d.location} (${d.latitude}, ${d.longitude}). Data pada form saat ini yang akan dikirim.`;
  if(!await ask(paused?{title:'Hari ini Anda jeda. Tetap absen?',body:'Hari ini ditandai untuk tidak absen (izin, cuti, atau sakit). '+info,ok:'Tetap kirim',icon:'skip'}:{title:'Kirim presensi sekarang?',body:info,ok:'Kirim presensi'}))return;
  const b=$('#run');busy(b,true,'Mengirim…');
  api('trigger',{method:'POST',body:JSON.stringify(d)}).then(r=>{toast(r.message||'Absen berhasil diproses.');burst()})
    .catch(err=>{if(err.code===401)return;toast(err.message||'Gagal menjalankan presensi.','err')})
    .finally(()=>{busy(b,false);status()})};

window.addEventListener('beforeunload',e=>{if(dirty()){e.preventDefault();e.returnValue=''}});

/* Menu bawah mengikuti posisi scroll */
if('IntersectionObserver' in window){
  const spy=new IntersectionObserver(es=>es.forEach(x=>{if(x.isIntersecting)$$('.nav a').forEach(a=>{const on=a.hash==='#'+x.target.id;a.classList.toggle('on',on);if(on)a.setAttribute('aria-current','page');else a.removeAttribute('aria-current')})}),{rootMargin:'-40% 0px -50% 0px'});
  ['#home','#set','#log'].forEach(s=>spy.observe($(s)))}

/* Jam picker: 07:00-23:59 WIB */
const pad=n=>String(n).padStart(2,'0'),tpm=$('#tpm'),tpb=$('#tpb');let tH=13,tM=30;
$('#tpq').innerHTML=['15:00','16:00','17:00'].map(t=>`<button type="button" data-q="${t}">${t}</button>`).join('');
$('#tph').innerHTML=Array.from({length:17},(_,i)=>7+i).map(h=>`<button type="button" data-hr="${h}">${pad(h)}</button>`).join('');
$('#tpn').innerHTML=Array.from({length:60},(_,i)=>`<button type="button" data-mn="${i}">${pad(i)}</button>`).join('');
function setT(v){const[h,m]=v.split(':').map(Number);tH=h;tM=m;$('#it').value=v;$('#tpv').textContent=v;
  $$('#tpm button').forEach(b=>{const d=b.dataset;b.classList.toggle('on',d.q?d.q===v:d.hr?+d.hr===tH:+d.mn===tM)})}
function tpo(on){tpm.hidden=!on;tpb.setAttribute('aria-expanded',on);if(!on)return;
  $$('#tpm .tpc').forEach(c=>{const o=c.querySelector('.on');if(o)c.scrollTop=o.offsetTop-(c.clientHeight-o.offsetHeight)/2});
  tpm.scrollIntoView({block:'nearest',behavior:'smooth'})}
tpb.onclick=()=>tpo(tpm.hidden);
tpm.addEventListener('click',e=>{const b=e.target.closest('button');if(!b||b.disabled)return;const d=b.dataset;
  if(d.q)setT(d.q);else if(d.hr){const h=+d.hr;setT(pad(h)+':'+pad(tM))}else setT(pad(tH)+':'+pad(+d.mn));sync()});
document.addEventListener('click',e=>{if(!tpm.hidden&&!e.target.closest('#tp'))tpo(false)});
document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!tpm.hidden){tpo(false);tpb.focus()}});
setT('13:30');

/* Animasi scroll: kartu muncul dengan pantulan tipis, garis progres di header */
let rvo;
function reveal(){
  if(!('IntersectionObserver' in window))return;
  rvo=rvo||new IntersectionObserver(es=>es.forEach(x=>{if(x.isIntersecting){x.target.classList.remove('pre');rvo.unobserve(x.target)}}),{threshold:.1});
  $$('.rv:not(.seen)').forEach(x=>{x.classList.add('seen');if(x.getBoundingClientRect().top>innerHeight*.92){x.classList.add('pre');rvo.observe(x)}})}
const hd=$('.top'),pg=$('#pg');let tk=0;
addEventListener('scroll',()=>{if(tk)return;tk=requestAnimationFrame(()=>{tk=0;const m=document.documentElement.scrollHeight-innerHeight,y=scrollY;pg.style.transform='scaleX('+(m>0?Math.min(1,y/m):0)+')';hd.classList.toggle('sc',y>8)})},{passive:true});

/* Mulai */
try {
  localStorage.removeItem('agenda.last');
  for (const storage of [localStorage, sessionStorage]) {
    const old=JSON.parse(storage.getItem(AK)||'null');
    if(old && 'password' in old) storage.removeItem(AK);
  }
} catch {}
if(new URLSearchParams(location.search).get('demo')==='1'){btnBypass.click()}else try{const s=localStorage.getItem(AK)||sessionStorage.getItem(AK);if(s){auth=JSON.parse(s);dash(auth.username)}else login()}catch(e){login()}
})();
;
/* Tutorial langkah demi langkah */
(()=>{
const $=s=>document.querySelector(s),root=$('#tour'),ring=$('#tring'),dim=$('#tdim'),card=$('#tcard');
const steps=[
 {w:1,t:'Selamat datang di Auto Absen',d:'Ikuti tur singkat ini untuk mengatur presensi otomatis. Hanya 5 langkah, sekitar satu menit.'},
 {el:'#hero',i:'home',t:'Cek status hari ini',d:'Kartu ini menunjukkan apakah presensi hari ini sudah tercatat. Tombol Absen sekarang mengirim presensi secara manual.'},
 {el:'#set .grp:nth-of-type(1)',i:'pin',t:'Isi lokasi presensi',d:'Tulis nama lokasi dan koordinatnya. Tombol Lokasi saat ini atau Titik kantor mengisinya otomatis.'},
 {el:'#set .grp:nth-of-type(2)',i:'note',t:'Tulis catatan harian',d:'Isi aktivitas, hal yang dipelajari, dan kendala. Aktivitas minimal 100 karakter.'},
 {el:'#set .grp:nth-of-type(3)',i:'repeat',t:'Aktifkan absen otomatis',d:'Pilih jam pengambilalihan antara 07:00 dan 23:59 WIB. Tekan Simpan setelah selesai mengubah.'},
 {el:'#log',i:'list',t:'Pantau riwayat',d:'Lihat hasil eksekusi bot dan logbook resmi MagangHub. Ketuk satu entri untuk membaca isinya.'}
];
let n=0;
const real=steps.length-1;
function place(){
 const s=steps[n];card.classList.remove('anchored','above','below');card.style.top='';
 if(s.w){ring.hidden=true;dim.style.clipPath='';return}
 const e=$(s.el);if(!e)return;ring.hidden=false;
 const r=e.getBoundingClientRect(),p=6,ch=card.offsetHeight,cw=card.offsetWidth;
 let top=Math.max(r.top-p,64),bottom=Math.min(r.bottom+p,innerHeight-ch-28);
 if(bottom<top+60)bottom=Math.min(r.bottom+p,innerHeight-4);
 const x=Math.max(r.left-p,6),w=Math.min(r.width+p*2,innerWidth-12),ht=Math.max(bottom-top,0);
 Object.assign(ring.style,{left:x+'px',top:top+'px',width:w+'px',height:ht+'px'});
 dim.style.clipPath='polygon(evenodd,0 0,100% 0,100% 100%,0 100%,0 0,'+x+'px '+top+'px,'+(x+w)+'px '+top+'px,'+(x+w)+'px '+(top+ht)+'px,'+x+'px '+(top+ht)+'px,'+x+'px '+top+'px)';
 if(top+ht+14+ch<=innerHeight-8){card.classList.add('anchored','below');card.style.top=(top+ht+14)+'px'}
 else if(top-14-ch>=8){card.classList.add('anchored','above');card.style.top=(top-14-ch)+'px'}
 const cl=card.getBoundingClientRect().left;card.style.setProperty('--ax',Math.max(18,Math.min(cw-32,x+28-cl))+'px')}
function show(){
 const s=steps[n];
 card.classList.toggle('mid',!!s.w);
 $('#tt-logo').hidden=!s.w;$('#tt-tile').hidden=!!s.w;if(s.i)$('#tt-i').setAttribute('href','#i-'+s.i);
 $('#tt-n').textContent='Langkah '+n+' dari '+real;$('#tt-title').textContent=s.t;$('#tt-d').textContent=s.d;
 $('#tt-dots').innerHTML=Array.from({length:real},(_,i)=>'<i'+(i<n?' class="on"':'')+'></i>').join('');
 $('#tt-back').hidden=n<2;$('#tt-skip').hidden=n>0&&n===steps.length-1;
 $('#tt-next').textContent=s.w?'Mulai tur':n===steps.length-1?'Selesai':'Lanjut';
 const e=s.el&&$(s.el);
 if(e)scrollTo({top:e.getBoundingClientRect().top+scrollY-76,behavior:'instant'});
 requestAnimationFrame(()=>{place();setTimeout(place,80)});
}
function end(done){root.hidden=true;try{$('#help').focus()}catch{}try{localStorage.setItem('agenda.tour','1')}catch{}if(done===true&&window.toast)toast('Tur selesai. Selamat mencoba!')}
window.startTour=()=>{if($('#vd').hidden)return;n=0;root.hidden=false;show();$('#tt-next').focus()};
$('#tt-next').onclick=()=>{if(n>=steps.length-1)end(true);else{n++;show()}};
$('#tt-back').onclick=()=>{if(n>1){n--;show()}};
$('#tt-skip').onclick=()=>end();
$('#help').onclick=()=>window.startTour();
addEventListener('resize',()=>{if(!root.hidden)place()});
addEventListener('scroll',()=>{if(!root.hidden)place()},{passive:true});
document.addEventListener('keydown',e=>{if(root.hidden)return;if(e.key==='Escape')end();if(e.key==='ArrowRight')$('#tt-next').click();if(e.key==='ArrowLeft')$('#tt-back').click()});
})();
;
/* Jam WIB langsung di kartu status */
(()=>{const d=document.getElementById('dt');if(!d)return;
const w=document.createElement('div'),c=document.createElement('div');c.className='clk';c.setAttribute('aria-hidden','true');
d.replaceWith(w);w.append(d,c);
const f=new Intl.DateTimeFormat('id-ID',{hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:false,timeZone:'Asia/Jakarta'});
const t=()=>{const p=Object.fromEntries(f.formatToParts(new Date()).map(x=>[x.type,x.value]));c.innerHTML=`${p.hour}:${p.minute}<i>:${p.second}</i><span>WIB</span>`};
t();setInterval(t,1000)})();

if('serviceWorker' in navigator&&location.protocol!=='file:')addEventListener('load',()=>navigator.serviceWorker.register('sw.js').catch(()=>{}));
