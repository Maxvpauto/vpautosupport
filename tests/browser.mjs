// Exercice de la vraie page du plugin sous Chrome avec un service de tickets fictifs.
import {createServer} from 'node:http';
import {readFileSync} from 'node:fs';
import {execFile} from 'node:child_process';
import {promisify} from 'node:util';
import {extname} from 'node:path';
import {fileURLToPath} from 'node:url';
import {tmpdir} from 'node:os';
import {mkdtempSync} from 'node:fs';

const root=fileURLToPath(new URL('../vpautosupport/',import.meta.url));
const config={endpoint:'/api',nativeURL:'/native',documentBase:'/docs',firstName:'Test',initials:'CI',
  csrf:'simulation',canCreate:true,maxBytes:5000000,urgencies:[2,3,4,5]};
const html=readFileSync(root+'templates/portal.html','utf8').replaceAll('@@ROOT@@','/public')
  .replace('@@CONFIG@@',JSON.stringify(config).replaceAll('"','&quot;'));
const base={subject:'Accès à mon application',status:5,urgency:3,categoryName:'Support',
  modified:'2026-01-02 09:00:00',created:'2026-01-01 09:00:00',revision:'test',canApprove:true,
  canRefuse:true,solutionId:5,solutionText:'Accès rétabli.'};
const cases=[{...base,id:300,technicians:['Camille Test'],teams:['Groupe masqué']},
  {...base,id:299,technicians:[],teams:['Service applications']},{...base,id:298,technicians:[],teams:[]}];

async function probe(){
  const output=document.getElementById('result');
  try{
    const frame=document.querySelector('iframe');
    const doc=frame.contentDocument;
    const find=selector=>doc.querySelector(selector);
    const check=(condition,message)=>{if(!condition)throw Error(message)};
    async function waitFor(fn){
      for(let i=0;i<100;i++){if(fn())return;await new Promise(r=>setTimeout(r,25))}
      throw Error('Chargement incomplet');
    }
    await waitFor(()=>find('#tickets [data-ticket="300"]'));
    find('#mine').click();
    await waitFor(()=>!find('#refresh').disabled);
    const row=id=>find('#tickets [data-ticket="'+id+'"]');
    check(row(300).innerText.includes('Camille Test')&&!row(300).innerText.includes('Groupe masqué'),'priorité');
    check(row(299).innerText.includes('Service applications'),'groupe');
    check(!row(298).innerText.includes('Assigné à'),'non affecté');
    check(!find('a[href*="stats.php"]'),'menu');
    check(doc.documentElement.scrollWidth<=doc.documentElement.clientWidth+1,'débordement liste');
    find('#tickets [data-decision="approve"]').click();
    check(find('#decision').open&&find('#decisionSubmit').disabled,'ouverture sans présélection');
    check(find('#decision').scrollWidth<=find('#decision').clientWidth+1,'débordement étoiles');
    find('#qualityStars input[value="5"]').click();
    check(find('#decisionSubmit').disabled,'deuxième note obligatoire');
    find('#speedStars input[value="3"]').click();
    check(!find('#decisionSubmit').disabled,'deux notes valides');
    find('#decision .close').click();
    check(!find('#decision').open,'annulation');
    output.textContent='PASS';
  }catch(e){output.textContent='FAIL '+e.message}
}
const server=createServer((req,res)=>{
  const url=new URL(req.url,'http://127.0.0.1');
  const path=url.pathname;
  const send=(type,body)=>{res.setHeader('Content-Type',type);res.end(body)};
  if(path==='/')return send('text/html; charset=utf-8','<!doctype html><meta charset="UTF-8"><div id="result">RUN</div><iframe height="860" width="'+Number(url.searchParams.get('w'))+'" src="/portal"></iframe><script>window.onload='+probe.toString()+'</script>');
  if(path==='/portal')return send('text/html; charset=utf-8',html);
  if(path==='/api')return send('application/json',JSON.stringify({ok:true,csrf:'test',tickets:cases}));
  if(/^\/public\/(css|js|images)\/[a-zA-Z0-9._-]+$/.test(path)){
    const types={'.js':'text/javascript','.css':'text/css','.svg':'image/svg+xml','.png':'image/png','.webp':'image/webp','.gif':'image/gif'};
    try{return send(types[extname(path)]||'application/octet-stream',readFileSync(root+path.slice(1)))}catch{}
  }
  res.writeHead(404);res.end();
});
await new Promise(resolve=>server.listen(0,'127.0.0.1',resolve));
try{
  for(const width of [390,768,1320]){
    const {stdout}=await promisify(execFile)('google-chrome',[
      '--headless','--disable-gpu','--no-first-run','--disable-background-networking',
      '--user-data-dir='+mkdtempSync(tmpdir()+'/vp-ci-'),'--virtual-time-budget=6500',
      '--dump-dom','http://127.0.0.1:'+server.address().port+'/?w='+width
    ],{timeout:25000});
    const result=stdout.match(/<div id="result">([^<]+)<\/div>/)?.[1];
    if(result!=='PASS')throw Error('Chrome '+width+'px · '+String(result));
    console.log('OK · Chrome '+width+'px · affectations, étoiles, annulation et largeur');
  }
}finally{server.close()}
