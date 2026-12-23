import {$, icon, safe, pic, names, routes, urg, signal, plain, current, resetCategory, clearError} from './catalog.js?v=1.1.0';

const config=JSON.parse(document.body.dataset.config);
document.body.removeAttribute('data-config');
const enabled=new Set(Array.isArray(config.urgencies)?config.urgencies.map(Number):[2,3,4,5]);
const levels=['Non définie','Très basse',...urg];
const available=[2,3,4,5].filter(n=>enabled.has(n));
const canCreate=config.canCreate!==false && available.length>0;
const impact=[
  '',
  'Une demande de confort sans contrainte de délai.',
  'Une question sans blocage.',
  'Vous travaillez plus lentement, avec une autre solution.',
  'Une tâche indispensable est impossible.',
  'Une activité critique est à l’arrêt, par exemple une vente en cours.'
];
for(const input of $('urgencies').querySelectorAll('input')){
  input.disabled=input.closest('label').hidden=!enabled.has(Number(input.value));
}
$('urgencies').classList.add('size'+available.length);
if(!canCreate){
  for(const entry of document.querySelectorAll('[data-page=new]'))entry.hidden=true;
  $('tracking').querySelector('.listTitle p').textContent=config.canCreate===false?
    'Consultation uniquement. Votre profil ne permet pas de créer une nouvelle demande.':
    'Création indisponible. Aucun niveau d’urgence n’est activé pour ce formulaire.';
}
const drawer=$('drawer'), modal=$('modal'), form=$('request'), answer=$('answer');
const initials=String(config.initials||'').slice(0,3);
$('avatar').textContent=initials;
$('firstName').textContent=config.firstName?' '+config.firstName:'';
function localURL(path){
  const u=new URL(path,location.href);
  if(u.origin!==location.origin || !/^https?:$/.test(u.protocol)) throw new Error('Adresse GLPI incorrecte.');
  return u;
}
$('native').href=localURL(config.nativeURL).href;
const maxBytes=Number(config.maxBytes);
const formatSize=n=>n>=1048576?(n/1048576).toLocaleString('fr-FR',{maximumFractionDigits:2})+' Mio':Math.ceil(n/1024)+' Kio';
const limits='5 fichiers JPG, PNG ou PDF, '+formatSize(maxBytes)+' au total';
$('fileLimit').textContent=limits;
$('replyLimit').textContent=limits;
const positive=n=>Number.isSafeInteger(Number(n))&&Number(n)>0;
const drafts=new Map();
let busy=false, loading=false, listError='', ready=false, tickets=[], active=null, detailId=0, generation=0, filter=0;
let lastRequest=Promise.resolve();
const expired='Votre session GLPI ne permet plus cette action. Rechargez la page et reconnectez-vous si nécessaire.';
const unknownResult='Envoi non confirmé. Consultez le ticket dans « Mes tickets » avant de réessayer pour éviter un doublon.';
// Serialize requests so that newer CSRF tokens cannot be overwritten by older responses.
function request(action,id=null,body=null){
  const task=lastRequest.then(async()=>{
    const url=localURL(config.endpoint);
    const options={cache:'no-store',credentials:'same-origin',mode:'same-origin',redirect:'error',
      headers:{Accept:'application/json'}};
    if(body){
      body.set('action',action);
      body.set('_glpi_csrf_token',config.csrf);
      options.method='POST';
      options.body=body;
    }else{
      url.searchParams.set('action',action);
      if(id) url.searchParams.set('id',id);
    }
    const controller=new AbortController();
    const timeout=setTimeout(()=>controller.abort(),body?120000:30000);
    let response,result;
    try{
      response=await fetch(url,{...options,signal:controller.signal});
      result=await response.json();
    }catch{
      if(response?.status===413)throw new Error('Ces fichiers dépassent la limite d’envoi du serveur.');
      if(response?.status===401||response?.status===403)throw new Error(expired);
      throw new Error(body?unknownResult:'Impossible de joindre GLPI. Vérifiez votre connexion ou rechargez la page pour vous reconnecter.');
    }finally{clearTimeout(timeout)}
    if(typeof result?.csrf==='string'&&result.csrf)config.csrf=result.csrf;
    if([401,403].includes(response.status))throw new Error(expired);
    if(result?.ok!==true||!response.ok)throw new Error(result?.error||([401,403].includes(response.status)?expired:'GLPI n’a pas pu traiter votre demande.'));
    if(body&&!positive(result.id))throw new Error(unknownResult);
    return result;
  });
  lastRequest=task.then(()=>{},()=>{});
  return task;
}

function uploads(prefix,zone){
  const input=$(prefix+'File'), list=$(prefix+'Files'), warn=$(prefix+'Warn'), drop=$(zone);
  let files=[];
  function render(){
    list.replaceChildren();
    for(const [index,file] of files.entries()){
      const row=document.createElement('div');
      row.className='file';
      row.innerHTML=icon('clip')+'<span></span><button type="button" class="miniIcon">'+icon('x')+'</button>';
      row.querySelector('span').textContent=file.name+' · '+formatSize(file.size);
      const remove=row.querySelector('button');
      remove.setAttribute('aria-label','Retirer '+file.name);
      remove.onclick=()=>{if(!busy){files.splice(index,1);warn.textContent='';render();input.focus()}};
      list.append(row);
    }
  }
  function add(incoming){
    if(busy)return;
    warn.textContent='';
    for(const file of incoming){
      if(!/\.(png|jpe?g|pdf)$/i.test(file.name)||!file.size){
        warn.textContent='Fichier refusé. Sélectionnez un fichier JPG, PNG ou PDF non vide.';continue;
      }
      if(files.some(f=>f.name===file.name&&f.size===file.size&&f.lastModified===file.lastModified))continue;
      if(files.length>=5 || files.reduce((total,f)=>total+f.size,file.size)>maxBytes){
        warn.textContent='Certains fichiers n’ont pas été ajoutés. Limite de '+limits+'.';continue;
      }
      files.push(file);
    }
    input.value='';render();
  }
  input.onchange=()=>add(Array.from(input.files));
  for(const kind of ['dragenter','dragover','drop','dragleave']){
    drop.addEventListener(kind,event=>{
      if(!event.dataTransfer?.types.includes('Files'))return;
      event.preventDefault();
      drop.classList.toggle('over',kind==='dragenter'||kind==='dragover');
      if(kind==='drop')add(Array.from(event.dataTransfer.files));
    });
  }
  return {
    get:()=>files.slice(),
    set:(value=[])=>{files=value.slice();input.value='';warn.textContent='';render()},
    appendTo:body=>{for(const f of files)body.append('files[]',f,f.name)}
  };
}
const mainAttach=uploads('main','dropMain'),replyAttach=uploads('reply','dropReply');
const states=['','Nouveau','En cours','Planifié','En attente','Résolu','Clos'];
const filters=['Tous','Ouverts','En attente','Résolus','Clos'];
function badge(n){
  const color=[4,0,1,1,2,3,4][n]??4;
  return '<span class="badge st'+color+'">'+(states[n]||'Autre statut')+'</span>';
}
function level(n,full=false){
  const label=levels[n]||levels[0];
  return '<span class="urgCell">'+signal(Math.max(0,Math.min(3,n-2)))+(full?'Urgence '+label.toLowerCase():label)+'</span>';
}
const parseDate=s=>Date.parse(String(s||'').replace(' ','T'));
function stamp(value,compact=false){
  const at=parseDate(value);
  if(!Number.isFinite(at))return 'Date indisponible';
  const date=new Date(at),now=new Date(),elapsed=Math.floor((now-at)/60000);
  if(compact && elapsed>=0){
    if(elapsed<1)return 'À l’instant';
    if(elapsed<60)return 'Il y a '+elapsed+' min';
    if(date.toDateString()===now.toDateString())return 'Il y a '+Math.floor(elapsed/60)+' h';
    if(date.toDateString()===new Date(now.getFullYear(),now.getMonth(),now.getDate()-1).toDateString())return 'Hier';
  }
  return date.toLocaleString('fr-FR',{day:'numeric',month:'short',year:date.getFullYear()!==now.getFullYear()?'numeric':undefined,
    hour:compact?undefined:'2-digit',minute:compact?undefined:'2-digit'});
}
function normalize(ticket){
  const category=String(ticket.categoryName||'').trim();
  const leaf=category.split(/\s*>\s*/).pop();
  // Only infer a product from an unambiguous GLPI category.
  const key=plain(leaf);
  const candidates=names.map((name,i)=>routes[name].some(([,glpi])=>glpi&&plain(glpi.split(' > ').at(-1))===key)?i:-1).filter(i=>i>=0);
  const index=candidates.length===1?candidates[0]:-1;
  return {...ticket,id:Number(ticket.id),subject:String(ticket.subject||'Sans titre'),status:Number(ticket.status),
    urgency:Number(ticket.urgency),index,categoryName:category,app:index>=0?names[index]:category||'Sans catégorie',leaf};
}
function picture(t){
  return t.index>=0?pic(t.index,true,t.leaf):'<span class="topicImg" aria-hidden="true">'+icon('ticket')+'</span>';
}
// The list and the detail share capabilities, but the server rechecks them on POST.
function canDecide(t,action){
  return t?.status===5 && positive(t.id) && typeof t.revision==='string' && t.revision.length>0 &&
    Number.isSafeInteger(t.solutionId) && t.solutionId>=0 &&
    ((action==='approve'&&t.canApprove===true)||(action==='refuse'&&t.canRefuse===true));
}
function decisionActions(t){
  const button=(action,label)=>canDecide(t,action)?
    '<button type="button" class="'+(action==='approve'?'primary':'secondary')+'" data-decision="'+action+
    '" data-ticket-id="'+t.id+'" aria-haspopup="dialog">'+(action==='approve'?icon('check'):'')+label+
    '<span class="sr"> · Ticket n° '+t.id+'</span></button>':'';
  const actions=button('approve','Valider la résolution')+button('refuse','Mon problème persiste');
  return actions?'<div class="resolutionActions">'+actions+'</div>':'';
}
function assignment(t){
  // Show people first. A group is useful only before a technician takes over.
  for(const entries of [t.technicians,t.teams]){
    if(!Array.isArray(entries))continue;
    const names=entries.filter(name=>typeof name==='string').map(name=>name.trim()).filter(Boolean);
    if(names.length)return 'Assigné à '+names.join(', ');
  }
  return '';
}
function ticketRow(t){
  const assigned=assignment(t);
  const line='<button class="lineGrid listItem" type="button" data-ticket="'+t.id+'"><span class="topic">'+picture(t)+
    '<span class="subjectLine"><strong>'+safe(t.subject)+'</strong><span class="smallname">#'+t.id+' · '+safe(t.app)+
    (assigned?' · <span class="assigned">'+safe(assigned)+'</span>':'')+'</span></span></span>'+
    badge(t.status)+level(t.urgency)+'<span class="date">'+stamp(t.modified||t.created,true)+'</span>'+icon('chev')+'</button>';
  const actions=decisionActions(t);
  return actions?'<div class="solvedRow">'+line+actions+'</div>':line;
}

const decision=$('decision'), decisionForm=$('decisionForm'), submitDecision=$('decisionSubmit');
const comment=$('decisionComment');
const scale={
  quality:['Très mauvaise','Mauvaise','Moyenne','Bonne','Excellente'],
  speed:['Très lente','Lente','Correcte','Rapide','Très rapide']
};
let pending=null;
for(const [name,labels] of Object.entries(scale)){
  $(name+'Stars').innerHTML=labels.map((label,i)=>{
    const text=(i+1)+' étoile'+(i?'s':'')+' sur 5 · '+label;
    return '<label title="'+text+'"><input class="sr" type="radio" name="'+name+'" value="'+(i+1)+'" required aria-label="'+text+'">'+
      '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2.4 15 8.6 21.8 9.6 16.9 14.4 18 21.2 12 18 6 21.2 7.1 14.4 2.2 9.6 9 8.6Z"/></svg></label>';
  }).join('');
}
function decisionValues(){
  if(!pending)return null;
  const {ticket,action}=pending;
  const {id,solutionId,revision}=ticket;
  const values={id,solutionId,revision,comment:comment.value.trim()};
  if(!canDecide(ticket,action)||comment.value.length>2000)return null;
  if(action==='refuse')return values.comment?values:null;
  for(const name of Object.keys(scale)){
    const value=decisionForm.elements.namedItem(name).value;
    if(!/^[1-5]$/.test(value))return null;
    values[name]=Number(value);
  }
  return values;
}
function updateDecision(){
  for(const name of Object.keys(scale)){
    const n=Number(decisionForm.elements.namedItem(name).value);
    $(name+'Score').textContent=scale[name][n-1]?n+'/5 · '+scale[name][n-1]:'';
  }
  submitDecision.disabled=busy||!decisionValues();
}
function openDecision(ticket,action){
  if(busy||decision.open||!canDecide(ticket,action))return;
  pending={ticket,action};
  const approve=action==='approve';
  decisionForm.reset();
  $('decisionTitle').textContent=approve?'Notez la résolution de votre ticket':'Mon problème persiste';
  $('decisionTicket').textContent='#'+ticket.id+' · '+ticket.subject;
  $('solutionText').textContent=String(ticket.solutionText||'').trim();
  $('proposedSolution').hidden=!$('solutionText').textContent;
  $('decisionHelp').textContent=approve?'Choisissez une note de 1 à 5 étoiles pour chaque critère. Les deux notes sont obligatoires pour clôturer le ticket.':
    'Décrivez ce qui ne fonctionne toujours pas. Le support recevra votre message et le ticket sera rouvert.';
  $('scores').hidden=$('scores').disabled=!approve;
  $('commentLabel').textContent=approve?'Commentaire (facultatif)':'Votre message au support (obligatoire)';
  comment.required=!approve;
  comment.placeholder=approve?'Que pouvons-nous améliorer ?':'Qu’avez-vous constaté après avoir essayé la solution ?';
  $('decisionError').textContent='';
  submitDecision.textContent=approve?'Valider et clôturer':'Rouvrir le ticket';
  updateDecision();
  decision.showModal();
  decision.scrollTop=0;
}
decisionForm.oninput=updateDecision;
decision.oncancel=ev=>{if(busy)ev.preventDefault()};
decision.onclose=()=>{
  if(decision.open)return;
  pending=null;
  decisionForm.reset();
  for(const id of ['decisionTicket','solutionText','decisionError'])$(id).textContent='';
};
decisionForm.onsubmit=async ev=>{
  ev.preventDefault();
  if(busy||!decision.open)return;
  const values=decisionValues();
  if(!values){updateDecision();return}
  const {action}=pending;
  const approve=action==='approve';
  const body=new FormData();
  for(const [key,value] of Object.entries(values))body.set(key,value);
  const label=submitDecision.textContent;
  busy=decisionForm.inert=submitDecision.disabled=true;
  decisionForm.setAttribute('aria-busy','true');
  submitDecision.textContent='Envoi en cours…';
  $('decisionError').textContent='';
  let result;
  try{
    result=await request(action,null,body);
    const status=Number(result.status);
    if(Number(result.id)!==values.id||(approve?status!==6:![1,2,3,4].includes(status)))throw new Error(unknownResult);
  }catch(error){
    $('decisionError').textContent=error.message;
    return;
  }finally{
    busy=decisionForm.inert=false;
    decisionForm.setAttribute('aria-busy','false');
    submitDecision.textContent=label;
    updateDecision();
    if($('decisionError').textContent)$('decisionError').focus();
  }
  decision.close();
  const notice=approve?'Merci pour vos notes. Votre ticket est clos.':'Ticket rouvert. Votre message a été transmis au support.';
  openTicket(values.id,notice,result.warning);
  refresh();
};

function drawList(){
  for(const b of $('filters').querySelectorAll('button'))b.setAttribute('aria-pressed',String(+b.dataset.where===filter));
  $('limitInfo').hidden=tickets.length<200;
  if(listError||!ready){
    const status='<p class="statusline">'+safe(listError||'Chargement des tickets…')+'</p>'+
      (listError?'<button class="secondary retry" data-reload>Réessayer</button>':'');
    $('recents').innerHTML=status;
    $('tickets').innerHTML=status;
    $('total').textContent='';
    $('count').hidden=true;
    return;
  }
  const open=tickets.filter(t=>t.status>=1&&t.status<=4).length;
  $('count').hidden=false;
  $('count').textContent=open;
  $('count').setAttribute('aria-label',open+' ticket'+(open===1?' ouvert':'s ouverts')+(tickets.length>=200?' sur les 200 derniers':''));
  $('recents').innerHTML=tickets.slice(0,3).map(t=>'<button class="recentRow" type="button" data-ticket="'+t.id+'">'+picture(t)+
    '<span class="recentText"><span class="rowMeta">#'+t.id+' · '+stamp(t.modified||t.created,true)+'</span><strong>'+safe(t.subject)+'</strong>'+badge(t.status)+'</span></button>').join('')||
    '<p class="statusline">Vous n’avez pas encore de ticket.</p>';
  const query=plain($('query').value.trim()).replace(/^#/,'');
  const results=tickets.filter(t=>{
    const statusMatch=!filter || (filter===1?t.status>=1&&t.status<=4:t.status===filter+2);
    return statusMatch && plain([t.id,t.subject,t.app,t.categoryName,t.entity].join(' ')).includes(query);
  });
  $('tickets').innerHTML=results.map(ticketRow).join('')||
    '<div class="empty"><span class="emptyicon">'+icon('search')+'</span><h3>'+(tickets.length?'Aucun ticket trouvé':'Vous n’avez pas encore de ticket')+'</h3>'+
    (tickets.length?'<p>Essayez un autre mot ou changez de statut.</p><button class="secondary" id="resetSearch">Afficher tous les tickets</button>':
    (canCreate?'<p>Vos demandes apparaîtront ici.</p><button class="secondary" data-page="new">Créer un ticket</button>':''))+'</div>';
  $('total').textContent=results.length+' ticket'+(results.length===1?'':'s')+' sur '+tickets.length+' · Les plus récents en premier';
}
$('filters').innerHTML=filters.map((label,i)=>'<button data-where="'+i+'">'+label+'</button>').join('');
$('query').oninput=drawList;
async function refresh(){
  if(loading)return;
  loading=true;$('refresh').disabled=true;$('tickets').setAttribute('aria-busy','true');
  try{
    const data=await request('list');
    if(!Array.isArray(data.tickets))throw new Error('La liste des tickets est indisponible.');
    tickets=data.tickets.filter(t=>positive(t?.id)).map(normalize).sort((a,b)=>parseDate(b.modified||b.created)-parseDate(a.modified||a.created)||b.id-a.id);
    ready=true;listError='';
  }catch(e){listError=e.message;tickets=[];ready=false}
  finally{loading=false;$('refresh').disabled=false;$('tickets').removeAttribute('aria-busy');drawList()}
}
function page(id){
  if(!canCreate)id='mine';
  const mine=id==='mine';
  $('creation').hidden=mine;$('tracking').hidden=!mine;
  $(mine?'new':'mine').removeAttribute('aria-current');$(id).setAttribute('aria-current','page');
  filter=0;$('query').value='';drawList();
  window.scrollTo(0,0);$('content').focus({preventScroll:true});
}

function renderThread(t){
  const messages=Array.isArray(t.messages)?t.messages:[];
  $('messages').innerHTML=messages.map((m,i)=>{
    const files=Array.isArray(m.files)?m.files:[];
    const links=files.filter(f=>positive(f?.id)).map(f=>{
      const url=localURL(config.documentBase);
      url.searchParams.set('docid',Number(f.id));
      url.searchParams.set('itemtype','Ticket');
      url.searchParams.set('items_id',t.id);
      return '<a class="file" href="'+safe(url.href)+'" target="_blank" rel="noopener noreferrer">'+icon('clip')+safe(f.name||'Pièce jointe')+'</a>';
    }).join('');
    const mine=m.mine===true;
    return '<article class="post'+(mine?'':' team')+'"><div class="postHead"><span class="postAvatar">'+(mine?safe(initials):icon('support'))+
      '</span><b>'+safe(mine?'Vous':m.author||'Support IT')+'</b><time>'+stamp(m.date)+'</time></div><p>'+safe(m.text)+'</p>'+links+'</article>';
  }).join('')||'<p class="statusline">Aucun échange disponible.</p>';
}
function showResult(message,warning=''){
  const el=$('actionResult');
  el.textContent=[message,warning].filter(Boolean).join(' ');
  el.hidden=!el.textContent;el.classList.toggle('caution',!!warning);
}
let opener=null;
async function openTicket(id,notice='',warning='',toBottom=false){
  if(!positive(id))return;
  const version=++generation;
  detailId=Number(id);active=null;
  $('ticketActions').replaceChildren();$('ticketActions').hidden=true;
  $('ticketTitle').textContent='Ticket n° '+detailId;
  $('ticketTag').textContent='';
  $('attributes').replaceChildren();$('context').hidden=true;
  $('answer').hidden=$('locked').hidden=$('retryDetail').hidden=$('historyTitle').hidden=true;
  $('messages').replaceChildren();
  $('detailStatus').hidden=false;$('detailStatus').textContent='Chargement du ticket…';
  showResult(notice,warning);
  if(!drawer.open){
    opener=document.activeElement;
    drawer.showModal();
  }
  drawer.querySelector('.close').focus({preventScroll:true});
  try{
    const data=await request('detail',detailId);
    if(version!==generation||!drawer.open)return;
    if(Number(data.ticket?.id)!==detailId)throw new Error('Détail du ticket indisponible.');
    const t=normalize(data.ticket);
    $('ticketTag').innerHTML='Ticket #'+t.id+badge(t.status);
    $('ticketTitle').textContent=t.subject;
    $('attributes').innerHTML='<span class="topic">'+picture(t)+'<span>'+safe(t.app)+'</span></span>'+level(t.urgency,true);
    $('context').textContent=['Ouvert le '+stamp(t.created),typeof t.entity==='string'&&!/^\d+$/.test(t.entity)?t.entity:'',assignment(t)].filter(Boolean).join(' · ');
    $('context').hidden=false;
    const actions=decisionActions(t);
    $('ticketActions').innerHTML=actions;$('ticketActions').hidden=!actions;
    renderThread(t);
    $('historyTitle').hidden=false;$('detailStatus').hidden=true;
    const can=t.canReply===true;
    $('answer').hidden=!can;$('locked').hidden=can||!!actions;
    $('locked').textContent=can?'':'Ce ticket est en lecture seule.';
    if(can){
      $('reply').value=drafts.get(t.id)?.text||'';
      replyAttach.set(drafts.get(t.id)?.files||[]);
    }else drafts.delete(t.id);
    active=t;
    $('conversation').scrollTop=toBottom?$('conversation').scrollHeight:0;
  }catch(error){
    if(version!==generation||!drawer.open)return;
    $('detailStatus').textContent=error.message;$('retryDetail').hidden=false;
  }
}
$('retryDetail').onclick=()=>openTicket(detailId,$('actionResult').textContent);
drawer.oncancel=ev=>{if(busy)ev.preventDefault()};
drawer.onclose=()=>{
  generation++;
  if(active?.canReply===true){
    const text=$('reply').value,files=replyAttach.get();
    if(text||files.length)drafts.set(active.id,{text,files});else drafts.delete(active.id);
  }
  $('reply').value='';replyAttach.set();
  active=null;$('messages').replaceChildren();
  const back=opener?.isConnected?opener:document.querySelector('[data-ticket="'+detailId+'"]:not([hidden])');
  if(back?.getClientRects().length)back.focus({preventScroll:true});
  else document.querySelector('nav [aria-current]')?.focus({preventScroll:true});
  detailId=0;opener=null;
};
function lock(target,locked){
  busy=locked;target.inert=locked;
  target.setAttribute('aria-busy',String(locked));
  const send=target.querySelector('button[type=submit]');
  send.disabled=locked;
  send.innerHTML=locked?'Envoi en cours…':icon('send')+(target===form?'Créer le ticket':'Répondre');
  for(const el of document.querySelectorAll('header button,aside button,#drawer .close')) el.disabled=locked;
  $('native').inert=locked;
}
form.onsubmit=async ev=>{
  ev.preventDefault();if(busy||!canCreate)return;
  clearError();
  const category=current('category'),urgency=current('urgency'),detail=$('specific').disabled?'':$('specific').value;
  const subject=$('subject').value.trim(),description=$('bodyText').value.trim();
  const extra=category===0?$('reference').value.trim():$('clientMail').disabled?'':$('clientMail').value.trim();
  const checks=[
    [category<0,'categoryGroup','Choisissez le sujet de la demande.'],
    [!$('specific').disabled&&!detail,'specific','Précisez le sujet concerné.'],
    [!$('clientMail').disabled&&!$('clientMail').validity.valid,'clientMail','Vérifiez l’adresse e-mail du client.'],
    [!subject,'subject','Indiquez un titre.'],
    [!description,'bodyText','Décrivez ce qui se passe.'],
    [!available.includes(urgency),'levels','Choisissez un niveau d’urgence.']
  ];
  for(const [invalid,id,message] of checks)if(invalid){
    const el=$(id);el.setAttribute('aria-invalid','true');
    el.insertAdjacentElement('afterend',$('error'));$('error').textContent=message;
    (el.querySelector('input:not(:disabled)')||el).focus();return;
  }
  const body=new FormData();
  for(const [key,value] of Object.entries({category,detail,extra,subject,description,urgency}))body.set(key,value);
  mainAttach.appendTo(body);
  lock(form,true);
  let result;
  try{result=await request('create',null,body)}
  catch(e){
    form.querySelector('.sendrow').before($('error'));
    $('error').textContent=e.message;
    $('error').scrollIntoView({block:'nearest'});
  }finally{lock(form,false)}
  if(!result)return;
  form.reset();resetCategory();mainAttach.set();page('mine');
  openTicket(result.id,'Ticket n° '+Number(result.id)+' créé.',result.warning);
  refresh();
};
answer.onsubmit=async ev=>{
  ev.preventDefault();
  if(busy||!active||active.canReply!==true)return;
  const text=$('reply').value.trim();
  if(!text){$('replyWarn').textContent='Écrivez un message pour répondre au support.';$('reply').focus();return}
  const id=active.id;
  const body=new FormData();
  body.set('id',id);body.set('text',text);replyAttach.appendTo(body);
  $('replyWarn').textContent='';lock(answer,true);
  let result;
  try{result=await request('reply',id,body)}
  catch(e){$('replyWarn').textContent=e.message}
  finally{lock(answer,false)}
  if(!result)return;
  drafts.delete(id);$('reply').value='';replyAttach.set();
  openTicket(id,'Votre réponse a été ajoutée.',result.warning,true);
  refresh();
};
$('reply').oninput=()=>{$('replyWarn').textContent=''};
document.addEventListener('click',ev=>{
  const btn=ev.target.closest('button');
  if(!btn||busy)return;
  if(btn.classList.contains('close'))btn.closest('dialog').close();
  else if(btn.dataset.page){page(btn.dataset.page);refresh()}
  else if(btn.dataset.decision){
    const id=Number(btn.dataset.ticketId);
    const ticket=drawer.open?active:tickets.find(t=>t.id===id);
    if(ticket?.id===id)openDecision(ticket,btn.dataset.decision);
  }
  else if(btn.dataset.ticket)openTicket(Number(btn.dataset.ticket));
  else if(btn.dataset.where!==undefined){filter=+btn.dataset.where;drawList()}
  else if(btn.id==='resetSearch'){filter=0;$('query').value='';drawList();$('query').focus()}
  else if(btn.id==='refresh'||btn.hasAttribute('data-reload'))refresh();
});
for(const dlg of [drawer,modal])dlg.addEventListener('click',ev=>{
  if(busy||ev.target!==dlg)return;
  const b=dlg.getBoundingClientRect();
  if(ev.clientX<b.left||ev.clientX>b.right||ev.clientY<b.top||ev.clientY>b.bottom)dlg.close();
});
$('guideBtn').onclick=$('readGuide').onclick=()=>{
  $('modalHeading').textContent='Comment utiliser le portail ?';
  $('modalContent').innerHTML=(canCreate?'<h3>Créer une demande</h3><p>Choisissez un outil ou recherchez-le par son nom. « Autres logiciels » affiche le reste du catalogue. Vous pouvez aussi choisir « Je ne sais pas ».</p>'+
    '<p>Décrivez le problème, indiquez quand il a commencé et qui est touché. Ne partagez jamais votre mot de passe.</p>'+
    '<h3>Choisir l’urgence</h3><ul>'+available.map(n=>'<li><b>'+levels[n]+'</b> — '+impact[n]+'</li>').join('')+'</ul>':
    '<h3>Consulter les demandes</h3><p>Vous pouvez rechercher vos tickets par titre, par numéro ou par application et les filtrer par statut.</p>')+
    '<h3>Reprendre un échange</h3><p>Dans « Mes tickets », ouvrez le ticket concerné. Si la réponse est disponible, votre message et les pièces jointes seront visibles dans le suivi public du ticket.</p>'+
    '<h3>Vérifier une résolution</h3><p>Ouvrez le ticket résolu pour lire la solution. Si le problème est réglé, choisissez « Valider la résolution », notez la qualité et la vitesse, puis validez pour clôturer le ticket. Annuler laisse le ticket résolu.</p>'+
    '<p>Si le problème persiste, choisissez « Mon problème persiste » et expliquez ce qui ne fonctionne toujours pas pour rouvrir le ticket.</p>';
  $('modalActions').innerHTML='<button class="primary close">Compris</button>';
  modal.showModal();modal.scrollTop=0;
};
window.addEventListener('pageshow',ev=>{if(ev.persisted)window.location.reload()});
resetCategory();
// A reminder may refer to a ticket outside the 200 most recent ones.
function linkedTicket(hash){
  const id=/^#ticket-([1-9]\d*)$/.exec(hash)?.[1];
  return positive(id)?Number(id):0;
}
const linkedId=linkedTicket(location.hash);
if(!canCreate||linkedId)page('mine');else drawList();
if(linkedId)openTicket(linkedId);
refresh();

