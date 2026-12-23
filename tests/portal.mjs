// Run from the repository root with Node.js 18+ using node tests/portal.mjs.
import {readFile} from 'node:fs/promises';

const file=path=>readFile(new URL('../vpautosupport/'+path,import.meta.url),'utf8');
const [js,html]=await Promise.all([file('public/js/portal.js'),file('templates/portal.html')]);

// In-memory browser and GLPI doubles. No external modules, network or production data.
let checked=0;
function check(condition,label){
  if(!condition)throw new Error(label);
  checked++;
}
const ids=Array.from(html.matchAll(/\bid="([^"]+)"/g),m=>m[1]);
check(new Set(ids).size===ids.length,'Unique DOM IDs');
check(!html.includes('?v=1.0.0')&&!js.includes('?v=1.0.0'),'Asset versions');
const noop=()=>{};
const elements=new Map();
const $=id=>{
  if(!elements.has(id)){
    check(ids.includes(id),'Missing DOM element #'+id);
    elements.set(id,{
      id,value:'',dataset:{},open:false,textContent:'',innerHTML:'',
      classList:{add:noop,toggle:noop,contains:()=>false},
      replaceChildren(){this.innerHTML=''},querySelectorAll:()=>[],querySelector(){return this},
      showModal(){this.open=true},close(){this.open=false;this.onclose?.()},
      addEventListener:noop,setAttribute:noop,removeAttribute:noop,focus:noop,
    });
  }
  return elements.get(id);
};
const fields={quality:{value:''},speed:{value:''}};
const form=$('decisionForm'),dialog=$('decision'),send=$('decisionSubmit'),comment=$('decisionComment');
form.elements={namedItem:name=>fields[name]};
form.reset=()=>{fields.quality.value=fields.speed.value=comment.value=''};
const config={nativeURL:'/native',endpoint:'/endpoint',csrf:'first',maxBytes:100000};
const document={
  body:{dataset:{config:JSON.stringify(config)},removeAttribute:noop},
  querySelectorAll:()=>[],querySelector:()=>null,
  addEventListener(type,fn){this[type]=fn},
};
const location={hash:'#ticket-401',origin:'https://test.invalid'};
class LocalUrl{
  constructor(path){
    this.protocol='https:';this.origin=location.origin;this.href=this.origin+path;this.searchParams=new Map();
  }
}
class Fields extends Map{set(key,val){return super.set(key,String(val))}}
const base={status:5,canApprove:true,canRefuse:true,id:31,subject:'<b>Exemple</b>',urgency:3,solutionId:0,
  revision:'revision-fixture',solutionText:'<b>Solution</b>'};
const rows=new Map([[31,{...base}],[401,{...base,id:401,solutionId:38,technicians:['  Léa Martin  ','Sam Test'],teams:['Support ERP']}]]);
const posts=[];
let csrf='first',sequence=0,mode='ok';
async function fakeFetch(url,options){
  const body=options.body,params=body||url.searchParams;
  const action=params.get('action'),id=Number(params.get('id'));
  let response={ok:true};
  if(action==='list')response.tickets=[rows.get(31)];
  else if(action==='detail')response.ticket=rows.get(id);
  else{
    check(options.method==='POST'&&options.credentials==='same-origin','Same-origin POST');
    check(body.get('_glpi_csrf_token')===csrf,'Renewed CSRF token');
    posts.push(body);
    if(mode==='error')response={ok:false,error:'Révision obsolète'};
    else if(mode==='wrong')response={ok:true,id:999,status:6};
    else{
      const status=action==='approve'?6:2;
      Object.assign(rows.get(id),{status,canApprove:false,canRefuse:false});
      Object.assign(response,{id,status});
    }
  }
  response.csrf=csrf='token-'+(++sequence);
  return {ok:response.ok,status:response.ok?200:409,json:async()=>response};
}
const context={
  document,window:{addEventListener:noop,scrollTo:noop},location,URL:LocalUrl,fetch:fakeFetch,
  FormData:Fields,AbortController:class {abort(){}},$,icon:()=>'',names:[],urg:[],signal:()=>'',plain:String,
  safe:s=>String(s??'').replace(/[<>"'&]/g,ch=>'&#'+ch.charCodeAt(0)+';'),resetCategory:noop,
};
const code=js.replace(/^import [^\n]+/,'');
const app=new Function(...Object.keys(context),'"use strict";\n'+code+
  '\nreturn {ticketRow,decisionActions,linkedTicket,idle:()=>lastRequest}')(...Object.values(context));
const decide=(id,action)=>document.click({target:{closest:()=>({
  classList:{contains:()=>false},dataset:{ticketId:String(id),decision:action},
})}});
const submit=()=>form.onsubmit({preventDefault:noop});
const input=(q,s,c='')=>{
  fields.quality.value=String(q);fields.speed.value=String(s);comment.value=c;form.oninput();
};

await app.idle();
check(!$('tracking').hidden&&$('drawer').open,'Reminder opens tracking and drawer');
check($('ticketTag').innerHTML.includes('#401')&&!$('tickets').innerHTML.includes('#401'),'Ticket outside current list');
check($('ticketActions').innerHTML.includes('data-decision="approve"'),'Action in detail');
check($('context').textContent.includes('Assigné à Léa Martin, Sam Test')&&!$('context').textContent.includes('Support ERP'),'Technicians take precedence in detail');
for(const technicians of [[],undefined,null,123,['   ',false,null]]){
  check(!app.ticketRow({...base,technicians}).includes('Assigné à'),'No label without an assignment');
  const grouped=app.ticketRow({...base,technicians,teams:['  Réseau & SI  ',null,'<ERP>']});
  check(grouped.includes('Assigné à Réseau &#38; SI, &#60;ERP&#62;')&&!grouped.includes('<ERP>'),'Escaped fallback for multiple teams');
  check(!app.ticketRow({...base,technicians,teams:[null,'  ']}).includes('Assigné à'),'No label for empty teams');
}
const assigned=app.ticketRow({...base,teams:['Support ERP'],technicians:['  Léa Martin  ',null,'<svg>']});
check(assigned.includes('Assigné à Léa Martin, &#60;svg&#62;')&&!assigned.includes('<svg>')&&!assigned.includes('Support ERP'),'Escaped technicians take precedence in list');
check($('tickets').innerHTML.includes('data-decision="refuse"'),'Action in list');
for(const hash of ['#ticket-0','#ticket-01','#ticket--2','#ticket-2x','#ticket-9007199254740992','?ticket=2']){
  check(app.linkedTicket(hash)===0,'Reject invalid hash '+hash);
}
for(const status of [1,2,3,4,6,9])check(!app.decisionActions({...base,status}),'Ignore status '+status);
for(const [canApprove,canRefuse] of [[true,false],[false,true],[false,false],[true,true]]){
  const row=app.ticketRow({...base,canApprove,canRefuse});
  check(row.includes('data-decision="approve"')===canApprove,'Approval permission');
  check(row.includes('data-decision="refuse"')===canRefuse,'Refusal permission');
  check(row.includes('data-ticket="31"')&&!row.includes('<b>Exemple</b>'),'Clickable title, escaped HTML');
  check(!row.split('</button>').some(fragment=>fragment.split('<button').length>2),'No nested buttons');
}
for(const patch of [{revision:''},{solutionId:-1},{canApprove:1,canRefuse:'yes'}]){
  check(!app.decisionActions({...base,...patch}),'Incomplete or invalid capability');
}
decide(401,'approve');
check(dialog.open&&send.disabled&&!$('scores').hidden&&!comment.required,'Rating form starts empty');
check($('solutionText').textContent===base.solutionText,'Solution displayed as plain text');
for(const name of ['quality','speed']){
  check($(name+'Stars').innerHTML.split('type="radio"').length===6,'Five radio inputs for '+name);
}
for(let q=1;q<=5;q++)for(let s=1;s<=5;s++){
  input(q,s);check(!send.disabled,'Valid rating pair '+q+' / '+s);
}
for(const [q,s,c] of [['',2],[2,''],[0,2],[6,2],[2,0],[2,6],[1.5,4],[2,3,'a'.repeat(2001)]]){
  input(q,s,c);check(send.disabled,'Invalid rating pair or comment');await submit();
}
dialog.close();
check(posts.length===0,'Cancel and invalid submits never close ticket');
decide(401,'approve');
input(5,3);
mode='error';
await submit();
check(dialog.open&&!send.disabled&&$('decisionError').textContent==='Révision obsolète','Recoverable backend error');
mode='wrong';
await submit();
check(dialog.open&&$('decisionError').textContent.length>0,'Unexpected response ID');
mode='ok';
const before=posts.length;
const pending=submit();
let prevented=false;
dialog.oncancel({preventDefault:()=>{prevented=true}});
check(prevented&&send.disabled&&form.inert,'Block cancel while posting');
await Promise.all([pending,submit()]);
await app.idle();
check(posts.length===before+1&&!dialog.open,'Double click sent a single POST');
const approval=posts.at(-1);
for(const [k,v] of Object.entries({action:'approve',id:'401',solutionId:'38',revision:base.revision,quality:'5',speed:'3',comment:''})){
  check(approval.get(k)===v,'Approval field '+k);
}
check($('ticketActions').hidden&&$('ticketTag').innerHTML.includes('Clos'),'Detail refreshed after approval');
$('drawer').close();
check(!$('tickets').innerHTML.includes('Assigné à'),'Initial list without technician');
rows.get(31).teams=['Applications'];
document.click({target:{closest:()=>$('refresh')}});
await app.idle();
check($('tickets').innerHTML.includes('Assigné à Applications'),'Show one team before a technician takes over');
rows.get(31).technicians=['Lou Test'];
document.click({target:{closest:()=>$('refresh')}});
await app.idle();
check($('tickets').innerHTML.includes('Assigné à Lou Test')&&!$('tickets').innerHTML.includes('Applications'),'Refresh shows new technician only');
decide(31,'refuse');
check(dialog.open&&comment.required&&$('scores').hidden&&$('scores').disabled,'Refusal requires message only');
for(const bad of ['','   ','x'.repeat(2001)]){
  input('','',bad);check(send.disabled,'Invalid refusal');await submit();
}
check(posts.length===before+1,'No invalid refusal posted');
input('','','  Toujours bloqué  ');
await submit();
await app.idle();
const refusal=posts.at(-1);
check(refusal.get('action')==='refuse'&&refusal.get('id')==='31'&&refusal.get('solutionId')==='0','Refusal without solution ID');
check(refusal.get('comment')==='Toujours bloqué'&&!refusal.has('quality')&&!refusal.has('speed'),'Trimmed message only');
check(!dialog.open&&$('tickets').innerHTML.includes('En cours')&&!$('tickets').innerHTML.includes('data-decision'),'List refreshed after refusal');
check($('ticketTag').innerHTML.includes('En cours')&&$('ticketActions').hidden,'Detail refreshed after refusal');
check($('context').textContent.includes('Assigné à Lou Test'),'Refreshed detail shows technician');
$('drawer').close();
rows.get(31).technicians=[];
rows.get(31).teams=["L'équipe <ERP>",'Réseau & SI'];
document.click({target:{closest:()=>({classList:{contains:()=>false},dataset:{ticket:'31'}})}});
await app.idle();
check($('context').textContent.includes("Assigné à L'équipe <ERP>, Réseau & SI"),'Plain text teams in detail');
$('drawer').close();
rows.get(31).teams=[];
$('mine').dataset.page='mine';
document.click({target:{closest:()=>$('mine')}});
await app.idle();
check(!$('tickets').innerHTML.includes('Assigné à'),'Returning to tracking refreshes assignment');
console.log('Portal UI simulation passed ('+checked+' checks).');
