"use strict";
const $=id=>document.getElementById(id);
const art={
 refresh:'<path d="M20 6v5h-5M4 18v-5h5M19.5 10a8 8 0 0 0-14-3M4.5 14a8 8 0 0 0 14 3"/>',

 plus:'<path d="M12 5v14M5 12h14"/><circle cx="12" cy="12" r="10"/><path d="M12 5v2m0 10v2M5 12h2m10 0h2" stroke="none"/>',
 ticket:'<path d="M2 5h20v5a2 2 0 0 0 0 4v5H2v-5a2 2 0 0 0 0-4V5ZM15 5v2m0 4v2m0 4v2"/>',
 help:'<circle cx="12" cy="12" r="9.5"/><path d="M9 9a3 3 0 1 1 4.5 2.6C12.4 12.2 12 12.9 12 14M12 17h.01"/>',

 down:'<path d="m6 9 6 6 6-6"/>',
 clip:'<path d="m20.5 11-8.6 8.6a6 6 0 0 1-8.5-8.5L12 2.6a4 4 0 0 1 5.7 5.6l-8.8 8.9a2 2 0 0 1-2.8-2.9l8-8"/>',
 lock:'<rect x="5" y="10" width="14" height="11" rx="2.5"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 5v2"/>',
 send:'<path d="m21 3-7 18-3-8-8-3 18-7ZM11 13 21 3"/>',
 arrow:'<path d="M4 12h16m-7-7 7 7-7 7"/>',
 chev:'<path d="m9 6 6 6-6 6"/>',

 x:'<path d="M6 6l12 12M6 18 18 6"/>',

 check:'<path d="m4 12 5 5L20 6"/>',
 info:'<circle cx="12" cy="12" r="9.5"/><path d="M12 11v5m0-9v.4"/>',
 search:'<circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>',
 support:'<path d="M3 15v-4a9 9 0 1 1 18 0v5a5 5 0 0 1-5 5h-4M7 11H5a2 2 0 0 0-2 2v3a2 2 0 0 0 2 2h2zm10 0h2a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-2z"/>',


 pc:'<rect x="2" y="3" width="20" height="14" rx="2.3" fill="#ecf4ff"/><path d="M12 17v4M7 21h10M2 13h20"/>',


 apps:'<g fill="#f6f1ff"><rect x="2.5" y="3" width="7.4" height="7.4" rx="1.6"/><rect x="2.5" y="14" width="7.4" height="7.4" rx="1.6"/><rect x="13.8" y="14" width="7.4" height="7.4" rx="1.6"/><rect x="14" y="2.8" width="7.3" height="7.3" rx="1.6" transform="rotate(15 17.65 6.45)"/></g>',
 shield:'<path fill="#eafbfc" d="M12 2c2.8 2 5.4 3.1 8 3.7v6C20 16 17 20 12 22c-5-2-8-6-8-10.3v-6C6.6 5.1 9.2 4 12 2Z"/><path d="m8.6 11.7 2.3 2.4 4.9-5"/>'
};
function icon(key){return '<svg viewBox="0 0 24 24" aria-hidden="true">'+art[key]+'</svg>'}
document.querySelectorAll('[data-i]').forEach(n=>n.outerHTML=icon(n.dataset.i));
const routes={"Swift":[["","ERP > ERP - Assistance"]],"Office 365":[["Outlook – messagerie et calendrier","Outlook"],["Teams","Teams"],["Excel","Excel"],["Word","Autre Software"],["Compte, licence ou activation","Compte Office/Licences"],["Autre outil Office 365","Autre Software"]],"VPauto.fr":[["","VPAuto.fr"]],"Aircall":[["","AirCall"]],"Application Parc":[["","Appli Parc"]],"Optim’VO":[["","Optim'VO"]],"Étincelle":[["","Etincelle"]],"SAP":[["","SAP"]],"Salesforce":[["","SalesForce"]],"Octime":[["","Octime"]],"Dashdoc":[["","Dashdoc"]],"Esker":[["","Esker"]],"CarCutter":[["","Carcutter"]],"Customer Portal":[["","CP"]],"Extranet":[["","Extranet"]],"VPauto Live":[["","Live"]],"Matériel et connexion":[["Ordinateur, écran ou accessoire","Matériel"],["Imprimante ou scanner","Matériel"],["Wi-Fi ou réseau","Infra/Réseau"],["Bureau à distance","RDS"],["Téléphone ou casque","Matériel"]],"Sécurité informatique":[["","Cybersécurité"]],"Photos":[["","Photos"]],"Statistiques et rapports":[["","Reporting"]],"Logiciel non listé":[["","Autre Software"]],"Je ne sais pas":[["",""]]};
const topics=["Adjudication","Acheteur","Alphabet","Appli Parc","Archivage","Création de véhicule","CPortal","Dashdoc","Décompte de vente","Doublon dossier","Facture Acheteur","Import Etincelle","Inspection","Intégration des docs","Invendu/réaffectation","Licence","Loting","Menu - Vue - Champs","Missiv","Modèle d’impression Carbone","OptimVO","Paiement","Publication","PV","Salesforce","UPC","Valeur des véhicules","Vendeur","Vente","Autre"];
const names=Object.keys(routes), urg=['Basse','Moyenne','Haute','Très haute'],hint=['Je peux travailler','Je suis ralenti','Je suis bloqué','Activité critique à l’arrêt'];

const safe=s=>String(s??'').replace(/[<>"'&]/g,ch=>'&#'+ch.charCodeAt(0)+';');
const signal=i=>'<span class="signal s'+i+'" aria-hidden="true">'+[0,1,2,3].map(q=>'<i class="'+(q<=i?'hit':'')+'"></i>').join('')+'</span>';

const markUrl=n=>n?safe(new URL('../images/'+n,import.meta.url).href):null;
const brands=["swift.webp",null,"logo-2.webp","logo-3.svg",null,"logo-5.webp","logo-6.gif","logo-7.svg","logo-8.svg","logo-9.png","logo-10.svg","logo-11.png","logo-12.png","logo-13.png","logo-14.png",null].map(markUrl);
const officeLogos=["word.svg","excel.svg","teams.svg","outlook.svg"].map(markUrl);
art.chart='<path d="M3 3v18h18M8 16V9m5 7V5m5 11v-4"/>';
art.photo='<rect x="3" y="3" width="18" height="18" rx="3"/><path d="m3 17 6-6 4 4 3-3 5 5"/><circle cx="15" cy="8" r="1"/>';
art.broadcast='<path d="m10 8 6 4-6 4z" fill="currentColor"/><path d="M6.5 6.8a7.5 7.5 0 0 0 0 10.4m11-10.4a7.5 7.5 0 0 1 0 10.4M4 4a11 11 0 0 0 0 16M20 4a11 11 0 0 1 0 16"/>';
const extraIcons=['pc','shield','photo','chart','apps','help'];
function pic(i,small=false,detail=''){
 const wrap=small?'topicImg':'tilePic';
 if(i===1){
  const labels=['Word','Excel','Teams','Outlook'],app=labels.findIndex(k=>detail.startsWith(k));
  if(app>=0)return '<span class="'+wrap+'" aria-hidden="true"><img src="'+officeLogos[app]+'" alt=""></span>';
  return '<span class="'+wrap+' logoIdx1" aria-hidden="true">'+officeLogos.slice(0,3).map((src,j)=>'<img src="'+src+'" alt="'+labels[j]+'">').join('')+'</span>';
 }
 let content=brands[i]?'<img alt="" src="'+brands[i]+'">':i===15?'<span class="onair">'+icon('broadcast')+'<b>LIVE</b></span>':i>=16?icon(extraIcons[i-16]):'<span class="plainmark">Parc</span>';
 return '<span class="'+wrap+' logoIdx'+i+'" aria-hidden="true">'+content+'</span>';
}
const highlights=[0,2,5,13,16,1];
const hotApps=[...new Set(highlights)].filter(i=>Number.isInteger(i)&&i>=0&&i<names.length&&i!==20);
const remaining=names.map((_,i)=>i).filter(i=>!hotApps.includes(i));
const rareApps=remaining.filter(i=>i<16||i===20).sort((a,b)=>a===20?1:b===20?-1:names[a].localeCompare(names[b],'fr'));
const serviceApps=remaining.filter(i=>i>=16&&i!==20);
const appLabel=i=>i===20?'Logiciel non listé':names[i];
const hints={0:'Dossiers, ventes, factures',2:'Site et comptes clients',5:'Estimations et reprises',13:'Espace client',16:'PC, Wi-Fi, casque…',1:'Word, Excel, Teams, Outlook'};
const choose=i=>'<button type="button" class="choice opt'+i+(i>=16&&i!==20?' service':'')+'" data-cat="'+i+'" aria-label="'+safe(appLabel(i))+'">'+pic(i)+'<strong>'+safe(appLabel(i))+'</strong>'+(hints[i]?'<small>'+safe(hints[i])+'</small>':'')+'</button>';
$('tiles').innerHTML=
 '<div class="tiles appTiles" id="appSet"'+(hotApps.length?'':' hidden')+'>'+hotApps.map(choose).join('')+'</div>'+
 '<button type="button" id="moreApps" class="moreApps" aria-controls="rareSet" aria-expanded="false">'+icon('apps')+'<span>Autres logiciels</span><small>Aircall, Étincelle, SAP, Salesforce…</small>'+icon('down')+'</button>'+
 '<div id="rareSet" class="rareSet" hidden>'+rareApps.map(choose).join('')+'</div>'+
 '<div class="otherCaption" id="otherCaption"'+(serviceApps.length?'':' hidden')+'>Autres sujets</div>'+
 '<div class="tiles serviceTiles" id="otherSet"'+(serviceApps.length?'':' hidden')+'>'+serviceApps.map(choose).join('')+'</div>';

$('urgencies').innerHTML=urg.map((n,i)=>'<label class="urg"><input type="radio" name="urgency" value="'+(i+2)+'" required><b>'+signal(i)+n+'</b><small>'+hint[i]+'</small></label>').join('');


const plain=str=>String(str).normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase();
const current=(n)=>{if(n==='category')return $('picker').hidden?chosen:-1;const a=document.querySelector('input[name="'+n+'"]:checked');return a?+a.value:-1};
const reason={0:'Objet Swift',1:'Application ou compte',16:'Équipement ou connexion'};
const examples=['Étiquette UPS non générée','Mes e-mails restent dans la boîte d’envoi','Le client ne peut pas se connecter','Les appels entrants ne sonnent plus','Véhicule introuvable sur le parc','Impossible de valider une estimation','Dossier inaccessible','Impossible de comptabiliser la facture','Fiche client introuvable','Impossible de poser mes congés','Le suivi du transport reste vide','Document en attente de traitement','Le détourage ne se lance pas','Le client ne reçoit pas le lien de connexion','Connexion à l’extranet impossible','Plus de son pendant la vente','Écran non détecté','Message suspect reçu ce matin','Photos absentes de la fiche du véhicule','Les ventes du jour manquent au rapport','Nom du logiciel et difficulté rencontrée'];
const baseHint=$('bodyText').placeholder;
let chosen=-1;
const forClients=[2,5,13,14,15];
const tips=[
 'Indiquez le numéro du dossier, l’immatriculation ou l’adresse e-mail du client dans le champ prévu. Précisez l’action qui bloque.',
 'Indiquez si le problème se produit dans le navigateur ou dans l’application installée, et si vos collègues le rencontrent aussi.',
 'Pour un problème d’accès, indiquez l’adresse utilisée par le client et précisez le message affiché. Ne demandez jamais son mot de passe.',
 'Précisez le sens de l’appel et l’heure du dernier essai. Pour un casque ou un combiné défectueux, choisissez « Matériel et connexion ».',
 'Indiquez le parc, la référence du véhicule et l’opération que vous tentiez de réaliser.',
 'Précisez le numéro de l’estimation et l’étape concernée. Ajoutez le mail du client si son accès est en cause.',
 'Précisez le dossier, la vue et le message affiché dans Étincelle.',
 'Précisez le type de pièce et sa référence, sans joindre de coordonnées bancaires.',
 'Indiquez la fiche concernée et le message affiché.',
 'Précisez le jour et la demande concernés.',
 'Indiquez le numéro de transport et l’étape concernée.',
 'Précisez la référence du document et son statut.',
 'Précisez le véhicule et la ou les photos concernées.',
 'Indiquez quelle étape bloque pour le client et, si nécessaire, son e-mail de connexion.',
 'Précisez le compte concerné et l’action qui échoue.',
 'Précisez la vente, la salle et le numéro du lot concerné. Indiquez si la vente peut se poursuivre.',
 'Indiquez votre site et votre bureau. Ajoutez si possible la référence du matériel.',
 'Ne cliquez sur aucun lien suspect. Indiquez l’heure, l’expéditeur et les éventuelles actions déjà réalisées, sans partager votre mot de passe.',
 'Précisez la référence du véhicule, la date de prise de vue et la photo manquante.',
 'Indiquez le nom du rapport, la période et le filtre utilisé.',
 'Pensez à préciser le nom du logiciel dans le titre.',
 'Décrivez ce que vous cherchiez à faire et ce qui s’est passé à la place. Le support choisira la catégorie adaptée.'
];
const aliases=[
 'ERP adjudication dossier bordereau UPS étiquette enchère BrickLead',
 'Outlook Microsoft Office O365 M365 mail e-mail Word Teams Excel licence OneDrive SharePoint calendrier PowerPoint messagerie bureautique boîte partagée',
 'site internet enchères compte connexion client',
 'téléphone appels téléphonie standard',
 'appli parc voiture véhicules tablette',
 'estimation client',
 'Notes Lotus Wendis Domino',
 'comptabilité facture B1',
 'CRM',
 'congés planning pointage badgeuse',
 'transport',
 'facture',
 'photos détourage',
 'CP CPortal portail client accès compte',
 'client pro accès VPautoPro',
 'vente direct son vidéo enchères diffusion',
 'matériel connexion téléphone casque combiné micro écran clavier ordinateur PC portable souris imprimante impression scanner WiFi réseau RDS internet bureau à distance VPN câble station écouteurs',
 'cybersécurité virus phishing mail suspect hameçonnage spam',
 'images photo',
 'PowerBI tableaux reporting',
 'application logiciel non répertorié autre software',
 'aide inconnu'
];
let rareOpen=false;
const appWords=s=>plain(s).replace(/[^a-z0-9]+/g,' ').trim();
function matchesApp(i,query){
 const direct=names.findIndex((name,n)=>appWords(name)===query||appWords(appLabel(n))===query);
 if(direct>=0)return direct===i;
 const terms=[names[i],appLabel(i),...aliases[i].split(' '),...routes[names[i]].map(row=>row[0])].map(appWords);
 const flat=query.replaceAll(' ','');
 return terms.some(s=>flat.length<3?s.includes(flat):s.replaceAll(' ','').includes(flat))||
   query.split(' ').every(word=>terms.some(s=>s.includes(word)));
}
function filterApps(){
 const key=appWords($('findApp').value),searching=!!key;
 const hits=new Set(names.map((_,i)=>i).filter(i=>!searching||matchesApp(i,key)));
 $('noApp').hidden=hits.size!==0;
 if(!hits.size)hits.add(21);
 $('tiles').classList.toggle('searching',searching);
 for(const btn of $('tiles').querySelectorAll('button[data-cat]'))btn.hidden=!hits.has(+btn.dataset.cat);
 $('appSet').hidden=(!searching&&rareOpen)||!hotApps.some(i=>hits.has(i));
 $('moreApps').hidden=searching;
 $('moreApps').setAttribute('aria-expanded',String(rareOpen));
 $('moreApps').setAttribute('aria-label',rareOpen?'Revenir aux raccourcis':'Autres logiciels');
 $('rareSet').hidden=searching?!rareApps.some(i=>hits.has(i)):!rareOpen;
 $('otherCaption').hidden=searching||rareOpen||!serviceApps.length;
 $('otherSet').hidden=(!searching&&rareOpen)||!serviceApps.some(i=>hits.has(i));
}
$('moreApps').onclick=()=>{rareOpen=!rareOpen;filterApps();$('categoryGroup').scrollIntoView({block:'nearest'})};
$('findApp').oninput=filterApps;
$('findApp').onkeydown=ev=>{
 if(ev.isComposing)return;
 if(ev.key==='Escape'){$('findApp').value='';filterApps();ev.preventDefault()}
 if(ev.key==='Enter'){
  ev.preventDefault();
  const hits=$('tiles').querySelectorAll('div:not([hidden]) > button[data-cat]:not([hidden])');
  if(hits.length===1&&$('noApp').hidden)hits[0].click();else hits[0]?.focus();
 }
};
function configureExtra(){
 if(chosen<0)rareOpen=false;
 $('findApp').value='';filterApps();
 const i=chosen,choices=i<0?[]:routes[names[i]],list=i===0?topics:choices.filter(r=>r[0]).map(r=>r[0]);
 $('tipTitle').textContent=i<0?'Pour gagner du temps':'À préciser dans le ticket';
 $('tip').textContent=tips[i]||'Cliquez sur un sujet pour afficher les précisions utiles. Si vous avez déjà signalé le problème, ajoutez un message au ticket existant.';
 $('extra').hidden=!list.length;$('extra').classList.toggle('withRef',i===0);
 $('specific').disabled=!list.length;$('specific').required=!!list.length;
 $('specLabel').textContent=reason[i]||'Précision';
 $('vehicle').hidden=$('reference').disabled=i!==0;if(i!==0)$('reference').value='';
 $('clientMail').value='';$('clientMail').disabled=$('accessField').hidden=!forClients.includes(i);
 $('specific').replaceChildren(new Option(i===0?'Choisissez un objet':'Choisissez une option',''),...list.map(s=>new Option(s,s)));
 $('subject').placeholder=examples[i]?'Ex. '+examples[i]:'Résumez votre demande en quelques mots';
 $('bodyText').placeholder=i===0?'Quelle action avez-vous tentée dans Swift ? Précisez le message d’erreur et le résultat attendu.':i===16?'Précisez le site, la salle, l’équipement et les symptômes.':i===17?'Indiquez le contexte et l’heure du signalement. Ne partagez aucun mot de passe.':forClients.includes(i)?'Que se passe-t-il ? Pour un problème d’accès, précisez le message affiché. Ne communiquez aucun mot de passe.':baseHint;
 $('picker').hidden=i>=0;$('picked').hidden=i<0;
 if(i>=0)$('picked').innerHTML=pic(i,true)+'<b>'+safe(appLabel(i))+'</b><button type="button" class="changeCat">Modifier '+icon('down')+'</button>';
}
function selectDetail(i,query){
 const term=appWords(query).replaceAll(' ','');
 if(!term)return '';
 const match=(i===1?[/^(outlook|calendrier|messagerie)$/, /^teams$/, /^excel$/, /^word$/, /^(licence|activation)$/, /^(powerpoint|onedrive|sharepoint)$/]:
  i===16?[/^(ecran|pc|ordinateur|souris|clavier|station)$/, /^(imprimante|scanner)$/, /^(wifi|reseau)$/, /^(rds|bureauadistance)$/, /^(casque|telephone|micro|combine)$/]:[]).findIndex(p=>p.test(term));
 return match>=0?routes[names[i]][match][0]:'';
}
function adjustExample(){
 const detail=$('specific').value;
 if(chosen===1){
  const samples=['Mes e-mails restent dans la boîte d’envoi','La réunion Teams ne démarre pas','Mon classeur ne s’ouvre plus','Le document Word ne s’ouvre plus','Office me demande de réactiver ma licence','Je ne peux plus ouvrir un dossier partagé'];
  const idx=routes[names[1]].findIndex(r=>r[0]===detail);
  $('subject').placeholder=idx<0?'Résumez votre demande en quelques mots':'Ex. '+samples[idx];
 }
 if(chosen===16){
  const samples=['Écran non détecté','Impossible d’imprimer un document','Le Wi-Fi ne se connecte plus','Ma session à distance ne démarre pas','Je n’entends plus rien dans mon casque'];
  const idx=routes[names[16]].findIndex(r=>r[0]===detail);
  $('subject').placeholder='Ex. '+(samples[idx]||examples[16]);
 }
}
$('specific').onchange=adjustExample;
$('tiles').onclick=ev=>{
 const btn=ev.target.closest('button[data-cat]');if(!btn)return;
 const i=+btn.dataset.cat,detail=selectDetail(i,$('findApp').value);
 if($('findApp').value){$('findApp').value='';filterApps()}
 if(i!==chosen){chosen=i;configureExtra()}else{$('picker').hidden=true;$('picked').hidden=false}
 if(detail)$('specific').value=detail;
 adjustExample();
 clearError();
 const field=!$('specific').disabled?$('specific'):!$('clientMail').disabled?$('clientMail'):$('subject');
 field.focus({preventScroll:true});$('categoryGroup').scrollIntoView({block:'nearest'});
};
$('picked').onclick=ev=>{
 if(!ev.target.closest('button'))return;
 $('picked').hidden=true;$('picker').hidden=false;
 rareOpen=rareApps.includes(chosen);
 $('findApp').value='';filterApps();
 const last=$('tiles').querySelector('[data-cat="'+chosen+'"]');
 if(last){last.focus({preventScroll:true});last.scrollIntoView({block:'nearest'})}
};

const form=$('request');
function clearError(){for(const el of form.querySelectorAll('[aria-invalid]'))el.removeAttribute('aria-invalid');$('error').textContent=''}
form.oninput=clearError;form.onchange=clearError;

function resetCategory(){chosen=-1;configureExtra();clearError()}
export {$,icon,safe,pic,names,routes,urg,signal,plain,current,resetCategory,clearError};
