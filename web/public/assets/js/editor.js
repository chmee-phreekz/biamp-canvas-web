/*
 * Editor (editor.php): Module aus einer Tesira-Datei auf Seiten ziehen, am Raster
 * und an Nachbarn einrasten, als Layout speichern. Gezeichnet wird mit canvas.js,
 * also genau so wie in der Bedienoberfläche.
 *
 * Gespeichert wird je Seite "panels" (Bedienfelder: Position, Modul, Optionen) und
 * daraus erzeugt "objects"/"cards" im normalen Layout-Format. Ein Panel belegt
 * ganze Rasterfelder; die sichtbare Karte ist rundum GAP/2 kleiner, dadurch ist
 * zwischen zwei Feldern immer GAP Abstand.
 */
(function(){
'use strict';
var W=1920,H=1080,TOP=56,GAP=16,HEAD=30,T=window.TesiraModules;
var $=function(s){return document.querySelector(s)};
function el(t,c,p,x){var e=document.createElement(t);if(c)e.className=c;if(x!=null)e.textContent=x;if(p)p.appendChild(e);return e}

/* ---- Module ---- */
var ICON={level:'M12 3v18M7 9h10v5H7z',select:'M4 6h11M4 12h11M4 18h11M19 6h.1M19 12h.1M19 18h.1',meter:'M6 20V9M12 20V4M18 20v-7',matrix:'M4 4h16v16H4zM4 12h16M12 4v16',preset:'M4 7h16v10H4zM9 12h6',params:'M4 7h9M17 7h3M4 17h3M11 17h9M15 5v4M9 15v4',free:'M4 5h16v14H4zM4 9h16',text:'M5 6h14M12 6v13M9 19h6',other:'M5 5h14v14H5z'};
/* Elemente ohne Tesira-Modul */
var ELEMENTS=[{tag:'',kind:'text',title:tr('Textfeld'),info:tr('Freier Text, z. B. Überschrift oder Hinweis')}];
var MODS=[],byTag={};
function setModules(list){MODS=T.prepare(list||[]);byTag=Object.create(null);MODS.forEach(function(m){byTag[m.tag]=m});open=Object.create(null)}
/** Modul eines Panels; fehlt es in der Tesira-Datei, gilt der gespeicherte Stand */
function modOf(p){var m=byTag[p.tag];return m&&m.kind===p.mod.kind?m:p.mod}
function noMod(p){return p.mod.kind==='text'||p.mod.kind==='free'}
function lost(p){return !noMod(p)&&MODS.length>0&&modOf(p)===p.mod}
function snapshot(m){var o={};['tag','type','kind','label','stereo','mixer','channels','sources','inputs','outputs','presets','min','max','bands','high'].forEach(function(k){if(m[k]!==undefined)o[k]=m[k]});return o}

/* ---- Eigene Namen: p.names überschreibt einzelne Beschriftungen eines Bedienfelds ---- */
var LISTS={channels:'c',sources:'s',inputs:'i',outputs:'o'};
/** Modul mit den eigenen Namen des Panels (nur zum Zeichnen; das Original bleibt unverändert) */
function named(p){var m=modOf(p),n=p.names,o={},k;if(!n)return m;for(k in m)o[k]=m[k];
  Object.keys(LISTS).forEach(function(l){if(m[l])o[l]=m[l].map(function(t,i){var v=n[LISTS[l]+(i+1)];return v===undefined?t:v})});
  if(m.presets)o.presets=m.presets.map(function(q){var v=n['q'+q.id];return v===undefined?q:{id:q.id,name:v}});return o}
/** Beschriftungen eines Panels zum Umbenennen: [{key, def (Original), group}] */
function labels(p){var m=modOf(p),r=[];
  function list(l,only){m[l].forEach(function(t,i){if(!only||only.indexOf(i+1)>=0)r.push({key:LISTS[l]+(i+1),def:t,group:l})})}
  if(m.kind==='free'){p.items.forEach(function(o,i){
      if(o.t==='grid')(o.items||[]).forEach(function(t,j){r.push({key:i+'.items.'+j,def:t,group:'sources'})});
      else if(o.t==='matrix'){(o.mx.rows||[]).forEach(function(t,j){r.push({key:i+'.rows.'+j,def:t,group:'inputs'})});(o.mx.cols||[]).forEach(function(t,j){r.push({key:i+'.cols.'+j,def:t,group:'outputs'})})}
      else if(o.cap&&!/^(fader|meter|edit|editspin|graph)$/.test(o.t))r.push({key:i+'.cap',def:o.cap,group:'texts'})});return r}
  if(m.kind==='level'){if(chans(p).length>1)list('channels',chans(p))}
  else if(m.kind==='meter')list('channels',chans(p));
  else if(m.kind==='select')list('sources');
  else if(m.kind==='matrix'){list('inputs');list('outputs')}
  else if(m.kind==='preset')m.presets.forEach(function(q){r.push({key:'q'+q.id,def:q.name,group:'presets'})});
  else if(m.kind==='params'){if(m.channels)list('channels',chans(p));if(m.type==='Mixer'&&m.outputs&&m.outputs.length)r.push({key:'o1',def:m.outputs[0],group:'outputs'});
    if(!m.channels)T.spec(m,[]).cols.forEach(function(c,i){if(c.title)r.push({key:'t'+i,def:c.title,group:'channels'})})}
  return r}
function setName(p,key,val,def){val=val.trim();p.names=p.names||{};if(!val||val===def)delete p.names[key];else p.names[key]=val;if(!Object.keys(p.names).length)delete p.names}

/* ---- Zustand ---- */
var S={grid:128,snap:true,run:false,page:1,sel:null,next:1,pages:[{id:1,name:tr('Seite {0}',1),panels:[]}],name:'',rev:'',tesira:'',dirty:false,view:'name'},undo=[],open={};
function page(){return S.pages.filter(function(p){return p.id===S.page})[0]}
function panel(id){return page().panels.filter(function(p){return p.id===id})[0]}
function save(){undo.push(JSON.stringify({page:S.page,pages:S.pages,next:S.next}));if(undo.length>60)undo.shift();S.dirty=true}
function doUndo(){if(!undo.length)return;var u=JSON.parse(undo.pop());S.page=u.page;S.pages=u.pages;S.next=u.next;S.sel=null;S.dirty=true;draw()}

/* ---- Größen ---- */
function up(v,g){return Math.ceil(v/g-0.001)*g}
function chans(p){var m=modOf(p),c=(p.ch||[]).filter(function(i){return i<=m.channels.length});if(m.kind==='params'&&!c.length)return m.channels.slice(0,16).map(function(_,i){return i+1});
  return c.length?c:(m.stereo?[1]:m.channels.map(function(_,i){return i+1}))}
function minSize(p){var s=minRaw(p);return{w:Math.min(W,s.w),h:Math.min(H-TOP,s.h)}}
/* ---- Felder aus Einzelteilen (kind "params", Aufbau aus modules.js) ---- */
var PH={toggle:46,editspin:58,lamp:30,fader:170,meter:150},GRAPH=170;
function specOf(p){var m=named(p),s=T.spec(m,m.channels?chans(p):[]);if(p.names)s.cols.forEach(function(c,i){if(p.names['t'+i]!==undefined)c.title=p.names['t'+i]});return s}
function colW(c){return c.items.some(function(i){return i.t==='editspin'})?124:c.items.length===1&&c.items[0].t==='meter'?62:84}
function specSize(p){var s=specOf(p),w=0,h=0,title=s.cols.some(function(c){return c.title});
  s.cols.forEach(function(c){w+=colW(c);var a=0;c.items.forEach(function(i){a+=PH[i.t]});h=Math.max(h,a)});
  return{w:Math.max(w,s.eq?320:100)+28,h:HEAD+GAP+14+(title?22:0)+h+(s.eq?GRAPH:0)}}
function buildSpec(p,m,add,ix,iy,iw,ih){var s=specOf(p),title=s.cols.some(function(c){return c.title}),sum=0,x=ix;
  if(s.eq){var need=specSize(p).h-HEAD-GAP-14-GRAPH,gh=Math.max(60,ih-need);
    if(s.cols.some(function(c){return c.items.some(function(i){return i.t==='fader'})}))gh=Math.max(60,Math.min(gh,ih*.45));
    add({t:'graph',eq:s.eq,tag:m.tag,poll:true},ix+4,iy,iw-8,gh-8,11);iy+=gh;ih-=gh}
  s.cols.forEach(function(c){sum+=colW(c)});
  s.cols.forEach(function(c){var w=colW(c)/sum*iw,y=iy,flex=0,fix=0,h;
    if(title){add({t:'static',cap:c.title},x,y,w,22,12);y+=22}
    c.items.forEach(function(i){if(i.t==='fader'||i.t==='meter')flex++;else fix+=PH[i.t]});
    c.items.forEach(function(i){h=PH[i.t];if(i.t==='fader'||i.t==='meter')h=Math.max(80,(ih-(title?22:0)-fix)/flex);
      var o={t:i.t,tag:m.tag,attr:i.attr,ch:i.ch,min:i.min,max:i.max,step:i.step,poll:i.poll},t=y;
      if(i.t==='toggle'||i.t==='lamp')o.cap=i.cap||'';
      else if(i.cap){add({t:'static',cap:i.cap},x,t,w,20,11);t+=20}
      add(o,x,t,i.t==='toggle'||i.t==='editspin'?w-8:w,y+h-t-(i.t==='toggle'||i.t==='editspin'?6:2),12);y+=h});
    x+=w})}
function minRaw(p){var m=modOf(p),n;
  switch(m.kind){
  case'level':n=chans(p).length;return{w:n>1?n*72+28:112,h:320};
  case'meter':n=chans(p).length;return{w:Math.max(112,n*44+28),h:192};
  case'params':return specSize(p);
  case'text':return{w:64,h:40};
  case'free':return{w:Math.max(48,p.bw*.5),h:Math.max(40,p.bh*.5)};
  case'select':return{w:112,h:HEAD+GAP+14+m.sources.length*30};
  case'matrix':return{w:110+m.outputs.length*26,h:HEAD+GAP+46+m.inputs.length*15};
  default:return{w:128,h:HEAD+GAP+14+m.presets.length*40}}}
function natural(p){var m=modOf(p),s=minSize(p),g=S.grid,n;
  if(m.kind==='level'){n=chans(p).length;s={w:n>1?n*88+28:128,h:512}}
  if(m.kind==='text')s={w:256,h:64};
  if(m.kind==='meter')s={w:Math.max(128,s.w),h:256};
  if(m.kind==='select')s={w:128,h:HEAD+GAP+14+m.sources.length*38};
  if(m.kind==='matrix')s={w:110+m.outputs.length*46,h:HEAD+GAP+50+m.inputs.length*26};
  return{w:Math.min(W,up(s.w,g)),h:Math.min(H-TOP,up(s.h,g))}}

/* ---- Aus Canvas übernommenes Feld: Elemente mit fester Lage, wachsen mit dem Feld ---- */
function buildFree(p,idx){var x=p.x+GAP/2,y=p.y+GAP/2,w=p.w-GAP,h=p.h-GAP,sx=w/p.bw,sy=h/p.bh,n=p.names||{};
  return{objects:p.items.map(function(q,i){var o=JSON.parse(JSON.stringify(q)),x2=Math.round(x+(q.x+q.w)*sx),y2=Math.round(y+(q.y+q.h)*sy);
      o.x=Math.round(x+q.x*sx);o.y=Math.round(y+q.y*sy);o.w=x2-o.x;o.h=y2-o.y;o.panel=idx;
      if(o.font)o.font.s=Math.max(9,Math.round(o.font.s*Math.min(sx,sy)));
      if(n[i+'.cap']!==undefined)o.cap=n[i+'.cap'];
      [['items',o],['rows',o.mx],['cols',o.mx]].forEach(function(l){if(l[1]&&l[1][l[0]])l[1][l[0]]=l[1][l[0]].map(function(t,j){var v=n[i+'.'+l[0]+'.'+j];return v===undefined?t:v})});
      return o}),
    card:{x:x,y:y,w:w,h:h,title:p.title,head:Math.round((p.head||0)*sy),plain:!!p.plain}}}
/** Layout aus einer Canvas-Datei in Bedienfelder zerlegen: je Karte der optimierten Ansicht ein Feld */
function fromCanvas(data){var d=window.CanvasOptimizer.optimize(data,{}),k=W/d.width,out=[],id=0,next=1;
  d.views.forEach(function(v){var cards=(v.cards||[]).map(function(c,i){var ix=c.x*k,iy=c.y*k,w=c.w*k,h=c.h*k;
      return{x:ix,y:iy,p:{id:next++,tag:'',title:c.title||'',mod:{kind:'free'},bw:w,bh:h,head:(c.head||0)*k,plain:!!c.plain,x:ix-GAP/2,y:iy-GAP/2,w:w+GAP,h:h+GAP,
        items:v.objects.filter(function(o){return o.panel===i&&o.t!=='pager'}).map(function(o){var q=JSON.parse(JSON.stringify(o));delete q.panel;
          q.x=o.x*k-ix;q.y=o.y*k-iy;q.w=o.w*k;q.h=o.h*k;if(q.font)q.font.s=o.font.s*k;return q})}}});
    /* Seiten, die höher sind als eine Editorseite, auf mehrere verteilen */
    var part=0,pg=null,start=0;cards.sort(function(a,b){return a.p.y-b.p.y||a.p.x-b.p.x});
    function open(at){part++;start=at;pg={id:++id,name:v.name+(part>1?' '+part:''),panels:[]};out.push(pg)}
    cards.forEach(function(c){var p=c.p;if(!p.items.length)return;
      var f=Math.min(1,(H-TOP)/p.h,W/p.w);p.w*=f;p.h*=f;
      if(!pg)open(TOP);else if(p.y-start+TOP+p.h>H+1)open(p.y);
      p.y=p.y-start+TOP;pg.panels.push(p)});
    if(!pg)open(TOP)});
  out.forEach(function(g){g.panels.forEach(function(p){var r=Math.round(p.x+p.w),b=Math.round(p.y+p.h);p.x=Math.max(0,Math.round(p.x));p.y=Math.max(TOP,Math.round(p.y));p.w=Math.min(W,r)-p.x;p.h=Math.min(H,b)-p.y});
    /* dichte Nachbarn: Überstand der Ränder je zur Hälfte wegnehmen */
    g.panels.forEach(function(a,i){g.panels.slice(i+1).forEach(function(b){if(!hits(a,b))return;
      var ox=Math.min(a.x+a.w,b.x+b.w)-Math.max(a.x,b.x),oy=Math.min(a.y+a.h,b.y+b.h)-Math.max(a.y,b.y),c;
      if(Math.min(ox,oy)>2*GAP)return;
      if(ox<oy){if(a.x>b.x){c=a;a=b;b=c}c=a.x+a.w-Math.ceil(ox/2);b.w-=c-b.x;b.x=c;a.w=c-a.x}
      else{if(a.y>b.y){c=a;a=b;b=c}c=a.y+a.h-Math.ceil(oy/2);b.h-=c-b.y;b.y=c;a.h=c-a.y}})})});
  return{pages:out,next:next}}

/* ---- Panel -> Layout-Objekte (gleiches Format wie die JSON-Layouts) ---- */
function build(p,idx){if(modOf(p).kind==='free')return buildFree(p,idx);
  var m=named(p),out=[],x=p.x+GAP/2,y=p.y+GAP/2,w=p.w-GAP,h=p.h-GAP;
  var ix=x+6,iw=w-12,iy=y+HEAD+4,ih=h-HEAD-10;
  function add(o,a,b,c,d,fs){o.x=Math.round(a);o.y=Math.round(b);o.w=Math.round(c);o.h=Math.round(d);o.font={s:fs||13};o.card=true;o.panel=idx;out.push(o)}
  var c,n,cw;
  if(m.kind==='level'){c=chans(p);n=c.length;cw=iw/n;
    c.forEach(function(ch,i){var a=ix+i*cw,t=iy,b=iy+ih;
      if(n>1){add({t:'static',cap:m.channels[ch-1]},a,t,cw,22,12);t+=24}
      if(p.mute!==false){add({t:'toggle',cap:'Mute',tag:m.tag,attr:'mute',ch:ch},a,t,cw-8,42,12);t+=52}
      if(p.val!==false){add({t:'edit',tag:m.tag,attr:'level',ch:ch,min:m.min,max:m.max},a,b-44,cw-8,36,14);b-=46}
      add({t:'fader',tag:m.tag,attr:'level',ch:ch,min:m.min,max:m.max},a,t,cw,b-t,11)})}
  if(m.kind==='meter'){c=chans(p);n=c.length;cw=iw/n;
    c.forEach(function(ch,i){add({t:'static',cap:m.channels[ch-1].replace(/^Chan(nel)? /,'')},ix+i*cw,iy,cw,22,12);
      add({t:'meter',tag:m.tag,attr:'level',ch:ch},ix+i*cw,iy+22,cw,ih-22,11)})}
  if(m.kind==='select')add({t:'grid',tag:m.tag,attr:'sourceSelection',rows:m.sources.length,cols:1,items:m.sources},ix,iy,iw,ih,13);
  if(m.kind==='matrix'){var lab=0;m.inputs.forEach(function(s){lab=Math.max(lab,s.length)});
    add({t:'matrix',tag:m.tag,attr:m.mixer==='standard'?'crosspoint':m.mixer?'crosspointLevelState':'input',
      mx:{mode:m.mixer?'xp':'router',rowTitle:'In',colTitle:'Out',rows:m.inputs,cols:m.outputs,head:40,labelW:lab*8+20}},ix,iy,iw,ih,Math.max(9,Math.min(13,(ih-40)/m.inputs.length*.62)))}
  if(m.kind==='text'){var bg=p.frame?10:0;add({t:'text',cap:p.text,align:p.align},x+bg,y,w-2*bg,h,p.size);out[0].font.b=!!p.bold;out[0].card=!!p.frame;return{objects:out,card:{x:x,y:y,w:w,h:h,title:'',head:0,plain:!p.frame}}}
  if(m.kind==='params')buildSpec(p,m,add,ix,iy,iw,ih);
  if(m.kind==='preset')m.presets.forEach(function(q,i){var bh=ih/m.presets.length;add({t:'button',cap:q.name,preset:q.id},ix,iy+i*bh,iw-8,bh-8,12)});
  return{objects:out,card:{x:x,y:y,w:w,h:h,title:p.title,head:HEAD}}}
function layout(full){return{editor:1,tesira:S.tesira,width:W,height:H,background:'#23262b',optimized:true,views:S.pages.map(function(pg){
  var o=[{t:'pager',x:0,y:0,w:W,h:TOP-6,font:{s:20},pages:S.pages.map(function(q){return{id:q.id,name:q.name}})}],c=[];
  pg.panels.forEach(function(p,i){var b=build(p,i);o=o.concat(b.objects);c.push(b.card)});
  var v={id:pg.id,name:pg.name,objects:o,cards:c};if(full)v.panels=pg.panels.map(function(p){var q=JSON.parse(JSON.stringify(p));q.mod=snapshot(modOf(p));return q});return v})}}

/* ---- Verbindung: beim Bearbeiten eine Attrappe (kein Zugriff aufs Gerät), beim Bedienen echt ---- */
var FAKE={gain:0,threshold:-20,gainReduction:0,responseTime:1000,attackTime:10,releaseTime:500,makeupGain:0,targetLevel:0,maxGain:5,maxAtten:5,minThreshold:-20,
  delay:0,slope:12,filterType:'BUTTERWORTH',bandwidth:1};
var fake={subscribe:function(t,a,c,f){var q=String(c||'').split(' ');
    f(/level$/i.test(a)?-18:a==='sourceSelection'||a==='input'?1:FAKE[a]!==undefined?FAKE[a]:a==='numBands'?(byTag[t]||{}).bands||0:
      a==='frequency'?(q.length>1?20*Math.pow(1000,1-(+q[0]-(q[1]==='2'?1:0))/((byTag[t]||{}).bands||2)):1000):q.length>1&&q[0]===q[1]);return function(){}},
  set:function(){},get:function(){},raw:function(){}},live=null;
function liveConn(){if(!live){live=new TesiraConnection();live.onStatus(function(open,ok,host,conf){S.link=open&&ok;
      S.linkText=!open?tr('Brücke nicht erreichbar'):conf===false?tr('Tesira-IP nicht eingestellt'):ok?tr('Verbunden mit {0}',host):tr('Warte auf Tesira {0}',host||'');status()})}return live}

/* ---- Zeichnen ---- */
var root=$('#root'),over=$('#over'),lines=$('#lines'),ghost=$('#ghost'),gx=$('#gx'),gy=$('#gy'),app;
function sync(){if(!app)return;var st=app.stage.style;over.style.left=st.left;over.style.top=st.top;over.style.transform=st.transform}
function draw(){var d=layout();
  if(!app){app=new CanvasApp(root,d,fake,{mode:'fit',onView:function(v){if(S.page!==v.id&&S.run){S.page=v.id;S.sel=null;setTimeout(draw,0)}},onResize:function(){app.fit();sync()}});root.appendChild(over)}
  else{app.conn=S.run?liveConn():fake;app.viewId=S.page;app.setData(d)}
  if(app.viewId!==S.page)app.showView(S.page);
  sync();
  over.className='over'+(S.run?' run':'');
  lines.style.top=TOP+'px';
  var g=S.grid+'px';lines.style.backgroundImage='linear-gradient(to right,rgba(140,140,140,.38) 1px,transparent 1px),linear-gradient(to bottom,rgba(140,140,140,.38) 1px,transparent 1px)';lines.style.backgroundSize=g+' '+g;
  [].slice.call(over.querySelectorAll('.hit')).forEach(function(e){over.removeChild(e)});
  page().panels.forEach(function(p){var e=el('div','hit'+(p.id===S.sel?' sel':'')+(lost(p)?' lost':''),over);e.dataset.id=p.id;pos(e,p);el('div','rs',e);
    e.addEventListener('pointerdown',function(ev){startMove(ev,p,e)});e.addEventListener('dblclick',function(ev){renameAt(p,toStage(ev))})});
  $('#empty').style.display=page().panels.length?'none':'';
  pages();palette();inspector();status();$('#undo').disabled=!undo.length;
  document.querySelectorAll('[data-grid]').forEach(function(b){b.classList.toggle('on',+b.dataset.grid===S.grid)});
  document.querySelectorAll('[data-run]').forEach(function(b){b.classList.toggle('on',(b.dataset.run==='1')===S.run)})}
function pos(e,r){e.style.left=r.x+'px';e.style.top=r.y+'px';e.style.width=r.w+'px';e.style.height=r.h+'px'}
function pages(){var t=$('#pages');t.innerHTML='';S.pages.forEach(function(p){var b=el('button',p.id===S.page?'on':'',t,p.name);b.type='button';
    if(p.id===S.page)b.title=tr('Seite umbenennen, verschieben, löschen');
    b.onclick=function(){if(S.page!==p.id){S.page=p.id;S.sel=null}else S.sel=S.sel==='page'||S.run?null:'page';draw()}});
  var a=el('button','',t,'+');a.type='button';a.title=tr('Neue Seite');a.setAttribute('aria-label',tr('Neue Seite'));a.onclick=function(){save();var id=Math.max.apply(0,S.pages.map(function(p){return p.id}))+1;S.pages.push({id:id,name:tr('Seite {0}',id),panels:[]});S.page=id;S.sel='page';draw()}}
function status(){var t=$('#state');root.classList.toggle('is-offline',S.run&&!S.link);
  t.textContent=S.run?(S.linkText||tr('Verbinde …')):S.dirty?tr('Nicht gespeichert'):S.rev?tr('Gespeichert'):'';$('#save').disabled=!S.dirty;
  $('#show').disabled=!S.rev}

/* ---- Einrasten ---- */
function hits(a,b){return a.x<b.x+b.w-1&&b.x<a.x+a.w-1&&a.y<b.y+b.h-1&&b.y<a.y+a.h-1}
function free(r,skip){return r.x>=0&&r.y>=TOP&&r.x+r.w<=W&&r.y+r.h<=H&&!page().panels.some(function(p){return p.id!==skip&&hits(r,p)})}
/** Kante an Nachbarn (Glue, bis 28 px) oder ans Raster setzen */
function snap1(v,len,edges,off,max){var best=null,bd=29;
  edges.forEach(function(e){[[e,e],[e-len,e]].forEach(function(q){var d=Math.abs(q[0]-v);if(d<bd){bd=d;best={v:q[0],line:q[1]}}})});
  if(!best&&S.snap){var g=S.grid;best={v:Math.round((v-off)/g)*g+off}}
  if(!best)best={v:Math.round(v)};
  best.v=Math.max(off,Math.min(max-len,best.v));return best}
function snapRect(x,y,w,h,skip){var ex=[],ey=[];
  page().panels.forEach(function(p){if(p.id===skip)return;
    if(y<p.y+p.h+40&&y+h>p.y-40)ex.push(p.x,p.x+p.w);
    if(x<p.x+p.w+40&&x+w>p.x-40)ey.push(p.y,p.y+p.h)});
  var a=snap1(x,w,ex,0,W),b=snap1(y,h,ey,TOP,H);return{x:a.v,y:b.v,w:w,h:h,lx:a.line,ly:b.line}}
function nearest(r,skip){if(free(r,skip))return r;var best=null,bd=1e9,g=32;
  var xs=[],ys=[];for(var i=0;i<=W-r.w;i+=S.grid)xs.push(i);for(i=TOP;i<=H-r.h;i+=S.grid)ys.push(i);
  page().panels.forEach(function(p){xs.push(p.x+p.w,p.x-r.w,p.x);ys.push(p.y+p.h,p.y-r.h,p.y)});
  xs.forEach(function(x){ys.forEach(function(y){var q={x:x,y:y,w:r.w,h:r.h},d=Math.hypot(x-r.x,y-r.y);if(d<bd&&free(q,skip)){bd=d;best=q}})});return best}
function showGhost(r,ok,txt){ghost.style.display='flex';ghost.className='ghost'+(ok?'':' bad');pos(ghost,{x:r.x+8,y:r.y+8,w:r.w-16,h:r.h-16});ghost.textContent=txt||'';
  gx.style.display=r.lx!=null?'block':'none';gy.style.display=r.ly!=null?'block':'none';
  if(r.lx!=null){gx.style.cssText+=';left:'+(r.lx-2)+'px;top:'+TOP+'px;width:4px;bottom:0'}if(r.ly!=null){gy.style.cssText+=';top:'+(r.ly-2)+'px;left:0;height:4px;right:0'}}
function hideGhost(){ghost.style.display=gx.style.display=gy.style.display='none'}
function toStage(ev){var r=over.getBoundingClientRect(),s=app.scale;return{x:(ev.clientX-r.left)/s,y:(ev.clientY-r.top)/s}}
function track(ev,move,end){function mv(e){if(e.pointerId===ev.pointerId)move(e)}
  function fin(e){if(e.pointerId!==ev.pointerId)return;document.removeEventListener('pointermove',mv);document.removeEventListener('pointerup',fin);document.removeEventListener('pointercancel',fin);end(e,e.type==='pointercancel')}
  document.addEventListener('pointermove',mv);document.addEventListener('pointerup',fin);document.addEventListener('pointercancel',fin)}

function startMove(ev,p,e){if(ev.button)return;ev.preventDefault();var rs=ev.target.className==='rs';
  if(S.sel!==p.id){S.sel=p.id;[].forEach.call(over.querySelectorAll('.hit'),function(h){h.classList.toggle('sel',h===e)});inspector()}
  var a=toStage(ev),r=null,moved=false;
  track(ev,function(v){var b=toStage(v),dx=b.x-a.x,dy=b.y-a.y;if(!moved&&Math.hypot(dx,dy)<6)return;moved=true;e.classList.add('drag');
    if(rs){var mn=minSize(p),x2=snap1(p.x+p.w+dx,0,page().panels.filter(function(q){return q!==p}).reduce(function(l,q){return l.concat(q.x,q.x+q.w)},[]),0,W).v,
        y2=snap1(p.y+p.h+dy,0,page().panels.filter(function(q){return q!==p}).reduce(function(l,q){return l.concat(q.y,q.y+q.h)},[]),TOP,H).v;
      r={x:p.x,y:p.y,w:x2-p.x,h:y2-p.y};if(r.w<mn.w)r.w=S.snap?up(mn.w,S.grid):mn.w;if(r.h<mn.h)r.h=S.snap?up(mn.h,S.grid):mn.h}
    else r=snapRect(p.x+dx,p.y+dy,p.w,p.h,p.id);
    showGhost(r,free(r,p.id),rs?r.w+' × '+r.h:p.title)},
  function(v,cancel){hideGhost();e.classList.remove('drag');if(!moved||cancel||!r)return;
    var q=rs?(free(r,p.id)?r:null):nearest(r,p.id);if(!q){toast(tr('Kein Platz an dieser Stelle'));return}
    save();p.x=q.x;p.y=q.y;p.w=q.w;p.h=q.h;draw()})}

/** Doppelklick: die Beschriftung unter dem Zeiger umbenennen, sonst den Titel */
function renameAt(p,at){var b=build(p,0),all=labels(p),m=modOf(p),hit=null;if(m.kind==='text'){S.sel=p.id;inspector();var ta=$('#insp textarea');if(ta){ta.focus();ta.select()}return}
  function find(k){return all.filter(function(l){return l.key===k})[0]}
  b.objects.forEach(function(o,i){if(hit||at.x<o.x||at.x>o.x+o.w||at.y<o.y||at.y>o.y+o.h)return;
    var fy=(at.y-o.y)/o.h,fx=(at.x-o.x)/o.w;
    if(m.kind==='free'){if(o.t==='grid')hit=find(i+'.items.'+Math.floor(fy*(o.rows||o.items.length))*(o.cols||1));
      else if(o.t==='matrix'){hit=cell(o,fx,fy,i+'.rows.',i+'.cols.',0)}else hit=find(i+'.cap')}
    else if(o.t==='grid')hit=find('s'+(Math.floor(fy*o.rows)+1));
    else if(o.t==='matrix')hit=cell(o,fx,fy,'i','o',1);
    else if(o.t==='button')hit=find('q'+o.preset);
    else if(o.t==='static')hit=all.filter(function(l){return((p.names||{})[l.key]||l.def).replace(/^Chan(nel)? /,'')===o.cap.replace(/^Chan(nel)? /,'')})[0]});
  function cell(o,fx,fy,r,c,base){var hh=(o.mx.head||40)/o.h,lw=(o.mx.labelW||40)/o.w;
    if(fx<lw&&fy>hh)return find(r+(Math.floor((fy-hh)/(1-hh)*o.mx.rows.length)+base));if(fy<hh&&fx>lw)return find(c+(Math.floor((fx-lw)/(1-lw)*o.mx.cols.length)+base))}
  if(hit)ask({text:tr('Neuer Name für „{0}“',hit.def),value:(p.names||{})[hit.key]||hit.def,buttons:[[tr('Übernehmen'),'s',1]]},function(a,v){save();setName(p,hit.key,v,hit.def);draw()});
  else if(!p.plain&&(p.title||at.y<p.y+GAP/2+HEAD))ask({text:tr('Titel'),value:p.title,buttons:[[tr('Übernehmen'),'s',1]]},function(a,v){save();p.title=v;draw()})}

function make(m){var p={tag:m.tag,title:m.title,mod:snapshot(m)};if(m.kind==='text'){p.title='';p.text=tr('Text');p.size=28;p.align='left'}return p}
function place(m,r){var p=make(m);p.id=S.next++;p.x=r.x;p.y=r.y;p.w=r.w;p.h=r.h;page().panels.push(p);return p}
function startDrag(ev,m){if(ev.button)return;var sx=ev.clientX,sy=ev.clientY,on=false,r=null,p=make(m),sz=natural(p),fly=$('#fly');
  track(ev,function(v){if(!on){if(Math.hypot(v.clientX-sx,v.clientY-sy)<6)return;on=true;if(S.run){S.run=false;draw()}fly.textContent=m.tag||m.title;fly.style.display='block'}
    fly.style.left=v.clientX+12+'px';fly.style.top=v.clientY+12+'px';
    var wr=$('#work').getBoundingClientRect(),inside=v.clientX>wr.left&&v.clientX<wr.right&&v.clientY>wr.top&&v.clientY<wr.bottom;
    if(!inside){r=null;hideGhost();return}var a=toStage(v);r=snapRect(a.x-sz.w/2,a.y-40,sz.w,sz.h,null);showGhost(r,free(r),m.title)},
  function(v,cancel){fly.style.display='none';hideGhost();if(cancel||!on||!r)return;var q=nearest(r);
    if(!q){toast(tr('Auf dieser Seite ist kein Platz mehr für {0}',m.tag));return}save();S.sel=place(m,q).id;draw()})}
function first(sz){for(var x=0;x<=W-sz.w;x+=S.grid)for(var y=TOP;y<=H-sz.h;y+=S.grid){var r={x:x,y:y,w:sz.w,h:sz.h};if(free(r))return r}return nearest({x:0,y:TOP,w:sz.w,h:sz.h})}
/** Ganze Gruppe anordnen. Matrizen nur, wenn die Gruppe nichts anderes enthält. */
function placeGroup(list){var was=S.dirty;save();var ord={level:0,select:1,meter:2,preset:3,matrix:4,params:5},miss=0,n=0,u=used();
  list=list.filter(function(m){return m.kind&&!u[m.tag]});
  if(list.some(function(m){return m.kind!=='matrix'}))list=list.filter(function(m){return m.kind!=='matrix'});
  /* Module mehrerer Gruppen (Liste nach Art): Gruppe in den Titel, sonst steht mehrfach "BG" da */
  var mixed=list.some(function(m){return m.group!==list[0].group}),pair={};list.forEach(function(m){if(m.kind==='select')pair[m.group+'|'+m.title]=1});
  list.sort(function(a,b){function k(m){var lv=m.kind==='level';return ord[m.kind]*4+(lv?(pair[m.group+'|'+m.title]?0:m.stereo||m.channels.length<2?1:2):0)}return k(a)-k(b)||T.order(a.tag,b.tag)});
  /* Quellwahl direkt unter den Fader gleichen Namens, Meter in die freien Plätze darunter */
  list.forEach(function(m){var sz=natural(make(m)),q=null,x,r,lv;
    if(m.kind==='select'){lv=page().panels.filter(function(p){var l=modOf(p);return l.kind==='level'&&l.group===m.group&&l.title===m.title})[0];
      if(lv){r={x:lv.x,y:lv.y+lv.h,w:sz.w,h:sz.h};if(free(r))q=r}}
    if(m.kind==='level')for(x=0;!q&&x<=W-sz.w;x+=S.grid){r={x:x,y:TOP,w:sz.w,h:sz.h};if(free(r))q=r}
    if(m.kind==='meter')for(var y=TOP+512;!q&&y<=H-sz.h;y+=S.grid)for(x=0;!q&&x<=W-sz.w;x+=S.grid){r={x:x,y:y,w:sz.w,h:sz.h};if(free(r)&&page().panels.some(function(p){return p.y+p.h===y&&p.x<=x&&p.x+p.w>=x+sz.w}))q=r}
    q=q||first(sz);if(q){r=place(m,q);if(mixed&&m.group&&r.title!==m.tag&&m.title!==m.label)r.title=m.group.replace(/_/g,' ')+' '+m.title;n++}else miss++});
  if(!n){undo.pop();S.dirty=was}S.sel=null;S.run=false;draw();toast(n?tr('{0} Module platziert',n)+(miss?', '+tr('{0} passten nicht mehr auf die Seite',miss):''):(miss?tr('Kein Platz mehr auf dieser Seite'):tr('Alles schon platziert')))}

/* ---- Modulliste ---- */
function used(){var u=Object.create(null);S.pages.forEach(function(g){g.panels.forEach(function(p){u[p.tag]=1;(p.items||[]).forEach(function(o){if(o.tag)u[o.tag]=1})})});return u}
function row(m,par,u){var r=el('div','mod'+(m.kind?'':' off'),par);
  r.innerHTML='<svg viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'+ICON[m.kind||'other']+'"/></svg>';
  el('b','',r,m.tag||m.title);if(u[m.tag])el('em','',r,'✓').title=tr('schon platziert');
  var lab=m.label&&m.label!==m.tag?m.label+' · ':'',i=el('span','',r,lab+m.info);
  if(m.unassigned){i.className='warn';i.textContent=tr('evtl. nicht verkabelt')+' · '+i.textContent}
  r.title=!m.type?m.info:m.tag+'\n'+m.type+(m.label?' „'+m.label+'“':'')+'\n'+m.info;if(!m.kind)return;
  r.tabIndex=0;r.setAttribute('role','button');
  function quick(){var z=first(natural(make(m)));if(!z){toast(tr('Kein Platz mehr auf dieser Seite'));return}save();S.run=false;S.sel=place(m,z).id;draw()}
  r.addEventListener('pointerdown',function(e){if(e.pointerType!=='touch')e.preventDefault();startDrag(e,m)});
  r.ondblclick=quick;r.onkeydown=function(e){if(e.key==='Enter'){e.preventDefault();e.stopPropagation();quick()}}}
function palette(){var L=$('#list'),top=L.scrollTop,q=$('#q').value.trim().toLowerCase(),nw=$('#new').checked,u=used();L.innerHTML='';
  delete u[''];
  ELEMENTS.forEach(function(m){if(!q||(m.title+' '+m.info).toLowerCase().indexOf(q)>=0)row(m,L,u)});
  document.querySelectorAll('[data-view]').forEach(function(b){b.classList.toggle('on',b.dataset.view===S.view)});
  if(!MODS.length){el('p','note',L,S.tesira?tr('Die Tesira-Datei „{0}“ ist nicht mehr vorhanden.',S.tesira):tr('Lade oben eine Tesira-Datei (.tmf) hoch. Danach stehen hier alle Module mit Instance Tag.'));return}
  var list=MODS.filter(function(m){return(!nw||(m.kind&&!u[m.tag]))&&(!q||(m.tag+' '+m.label+' '+[].concat(m.sources||[],m.channels||[],m.inputs||[],m.outputs||[]).join(' ')).toLowerCase().indexOf(q)>=0)});
  if(!list.length){el('p','note',L,tr('Kein Modul gefunden.'));return}
  if(S.view==='az'){list.forEach(function(m){row(m,L,u)});L.scrollTop=top;return}
  // Gruppen immer aus allen Modulen bilden, damit sie beim Suchen gleich bleiben
  T[S.view==='type'?'byType':'byName'](MODS).forEach(function(g){var items=g.items.filter(function(m){return list.indexOf(m)>=0});if(!items.length)return;
    var id=S.view+'|'+g.label,d=el('details','grp',L),s=el('summary','',d);d.open=!!(q||open[id]);
    s.appendChild(document.createTextNode(g.label));el('i','',s,items.length);
    if(!g.single&&items.some(function(m){return m.kind&&!u[m.tag]})){var b=el('button','btn',s,tr('Alle platzieren'));b.type='button';b.title=tr('Diese Gruppe automatisch auf der Seite anordnen');b.onclick=function(e){e.preventDefault();e.stopPropagation();placeGroup(items)}}
    d.addEventListener('toggle',function(){if(!q)open[id]=d.open});
    items.forEach(function(m){row(m,d,u)})});
  L.scrollTop=top}

/* ---- Eigenschaften ---- */
function pageInspector(I){var p=page(),i=S.pages.indexOf(p);I.className='insp on';el('b','',I,tr('Seite'));
  var l=el('label','',I,tr('Name')),t=el('input','',l);t.type='text';t.value=p.name;t.onchange=function(){save();p.name=t.value.trim()||p.name;draw()};
  var r=el('div','row',I);[['←',-1,tr('Nach links')],['→',1,tr('Nach rechts')]].forEach(function(d){var b=el('button','btn',r,d[0]);b.type='button';b.title=d[2];b.setAttribute('aria-label',d[2]);
    b.disabled=!S.pages[i+d[1]];b.onclick=function(){save();S.pages.splice(i,1);S.pages.splice(i+d[1],0,p);draw()}});
  var x=el('button','btn',r,tr('Seite löschen'));x.type='button';x.disabled=S.pages.length<2;x.onclick=function(){save();S.pages.splice(i,1);S.page=(S.pages[i]||S.pages[i-1]).id;S.sel=null;draw()}}
function inspector(){var I=$('#insp');I.innerHTML='';if(S.sel==='page'&&!S.run)return pageInspector(I);
  var p=S.sel&&panel(S.sel);I.className='insp'+(p&&!S.run?' on':'');if(!p)return;var m=modOf(p);
  if(m.kind==='free'){var tags=[];p.items.forEach(function(o){if(o.tag&&tags.indexOf(o.tag)<0)tags.push(o.tag)});if(tags.length)el('code','',I,tags.join(', '));else el('b','',I,tr('Beschriftung'))}
  else if(m.tag)el('code','',I,m.tag);else el('b','',I,tr('Textfeld'));
  var x=el('button','x',I,'×');x.setAttribute('aria-label',tr('Schließen'));x.onclick=function(){S.sel=null;draw()};
  if(lost(p))el('p','lost',I,tr('Dieses Modul gibt es in der gewählten Tesira-Datei nicht (mehr).'));
  if(m.kind==='text')textInspector(I,p);
  else if(!p.plain){var l=el('label','',I,tr('Titel'));var t=el('input','',l);t.type='text';t.value=p.title;t.onchange=function(){save();p.title=t.value;if(m.kind==='free'&&t.value&&!p.head)roomForTitle(p);draw()}}
  function chk(par,txt,on,fn){var c=el('label','chk',par),i=el('input','',c);i.type='checkbox';i.checked=on;c.appendChild(document.createTextNode(txt));i.onchange=function(){save();fn(i.checked);draw()}}
  names(I,p);
  if(m.kind==='level'){chk(I,tr('Mute-Taste'),p.mute!==false,function(v){p.mute=v});chk(I,tr('Wert anzeigen'),p.val!==false,function(v){p.val=v});
    el('p','',I,tr('Bereich aus Tesira: {0} bis {1} dB',m.min,m.max)+(m.stereo?', '+tr('L/R gekoppelt'):''))}
  if((m.kind==='level'&&!m.stereo||m.kind==='meter'||m.kind==='params'&&m.channels)&&m.channels.length>1){el('p','',I,tr('Kanäle'));var f=el('fieldset','',I),c=chans(p);
    m.channels.forEach(function(n,i){chk(f,n,c.indexOf(i+1)>=0,function(v){var a=chans(p).filter(function(q){return q!==i+1});if(v)a.push(i+1);a.sort(function(a,b){return a-b});if(a.length){p.ch=a;fit(p)}})})}
  var r=el('div','row',I),d=el('button','btn',r,tr('Löschen'));d.onclick=del;
  function fit(p){var n=natural(p),q={x:p.x,y:p.y,w:n.w,h:p.h};if(n.w<p.w||free(q,p.id))p.w=n.w;}}
/** Feld aus Canvas ohne Titelzeile: Platz dafür schaffen (Inhalt rückt nach unten) */
function roomForTitle(p){p.items.forEach(function(o){o.y+=HEAD});p.bh+=HEAD;p.head=HEAD;var q={x:p.x,y:p.y,w:p.w,h:p.h+HEAD};if(free(q,p.id))p.h=q.h}
function names(I,p){var all=labels(p);if(!all.length)return;var d=el('details','names',I);d.open=S.names!==false;d.ontoggle=function(){S.names=d.open};
  el('summary','',d,tr('Namen')+' ('+all.length+')');var last='',HD={inputs:tr('Eingänge'),outputs:tr('Ausgänge')},two=all.some(function(l){return l.group==='outputs'});
  all.forEach(function(l){if(two&&HD[l.group]&&l.group!==last)el('p','',d,HD[l.group]);last=l.group;
    var i=el('input','',d);i.type='text';i.maxLength=80;i.value=(p.names||{})[l.key]!==undefined?p.names[l.key]:l.def;i.placeholder=l.def;i.title=tr('Original: {0}',l.def);i.setAttribute('aria-label',l.def);
    i.onchange=function(){save();setName(p,l.key,i.value,l.def);draw()}});
  el('p','',d,tr('Leer lassen für den ursprünglichen Namen.'))}
function textInspector(I,p){var l=el('label','',I,tr('Text')),t=el('textarea','',l);t.rows=3;t.value=p.text;t.onchange=function(){save();p.text=t.value;draw()};
  var r=el('div','row',I),sl=el('label','',r,tr('Schriftgröße')),n=el('input','',sl);n.type='number';n.min=10;n.max=200;n.value=p.size;n.onchange=function(){var v=Math.max(10,Math.min(200,Math.round(+n.value)||p.size));save();p.size=v;draw()};
  var al=el('label','',r,tr('Ausrichtung')),s=el('select','',al);[['left',tr('Links')],['center',tr('Mitte')],['right',tr('Rechts')]].forEach(function(a){var o=el('option','',s,a[1]);o.value=a[0]});s.value=p.align;s.onchange=function(){save();p.align=s.value;draw()};
  [['bold',tr('Fett')],['frame',tr('Mit Hintergrund')]].forEach(function(a){var c=el('label','chk',I),i=el('input','',c);i.type='checkbox';i.checked=!!p[a[0]];c.appendChild(document.createTextNode(a[1]));i.onchange=function(){save();p[a[0]]=i.checked;draw()}})}
function del(){if(!S.sel||S.sel==='page')return;save();page().panels=page().panels.filter(function(p){return p.id!==S.sel});S.sel=null;draw()}
var tt;function toast(s){var t=$('#toast');t.textContent=s;t.style.display='block';clearTimeout(tt);tt=setTimeout(function(){t.style.display='none'},2600)}

/* ---- Bedienung ---- */
document.querySelectorAll('[data-grid]').forEach(function(b){b.onclick=function(){S.grid=+b.dataset.grid;draw()}});
document.querySelectorAll('[data-run]').forEach(function(b){b.onclick=function(){S.run=b.dataset.run==='1';S.sel=null;draw()}});
$('#snap').onchange=function(){S.snap=this.checked};$('#undo').onclick=doUndo;
$('#q').oninput=$('#new').onchange=palette;
document.querySelectorAll('[data-view]').forEach(function(b){b.onclick=function(){S.view=b.dataset.view;$('#list').scrollTop=0;palette()}});
over.addEventListener('pointerdown',function(e){if(e.target===over||e.target===lines){S.sel=null;draw()}});
document.addEventListener('keydown',function(e){if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){e.preventDefault();if(document.activeElement)document.activeElement.blur();saveAll();return}
  if($('#dlg').open||/INPUT|SELECT|TEXTAREA/.test(e.target.tagName))return;
  if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='z'){e.preventDefault();doUndo();return}
  var p=S.sel&&panel(S.sel);if(!p||S.run)return;if(e.key==='Delete'||e.key==='Backspace'){e.preventDefault();del();return}
  var d={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key];if(!d)return;e.preventDefault();
  var r={x:p.x+d[0]*S.grid,y:p.y+d[1]*S.grid,w:p.w,h:p.h};if(free(r,p.id)){save();p.x=r.x;p.y=r.y;draw()}});

/* ---- Laden und Speichern ---- */
function api(url,body,cb){var x=new XMLHttpRequest();x.open(body?'POST':'GET','api/editor.php'+url);
  if(body&&!(body instanceof FormData)){x.setRequestHeader('Content-Type','application/json');body=JSON.stringify(body)}
  x.onload=function(){var d=null;try{d=JSON.parse(x.responseText)}catch(e){}cb(x.status===200&&d?null:(d&&d.error)||tr('Fehler')+' '+x.status,d||{})};
  x.onerror=function(){cb(tr('Server nicht erreichbar'),{})};x.send(body||null)}
/** Rückfrage: opts {text, value (Eingabefeld), buttons:[[Text, Wert, wichtig]]}; Abbrechen ruft nichts auf */
function ask(o,cb){var d=$('#dlg'),f=d.querySelector('form');f.innerHTML='';el('p','',f,o.text);var i=null;
  if(o.value!=null){i=el('input','',f);i.value=o.value;i.maxLength=80;i.setAttribute('aria-label',o.text)}
  var r=el('div','row',f),c=el('button','btn',r,tr('Abbrechen'));c.type='button';c.onclick=function(){d.close()};
  o.buttons.forEach(function(b){var x=el('button','btn'+(b[2]?' pri':''),r,b[0]);x.type=b[2]?'submit':'button';if(!b[2])x.onclick=function(){d.close();cb(b[1],i&&i.value.trim())}});
  f.onsubmit=function(e){e.preventDefault();if(i&&!i.value.trim())return;d.close();cb(o.buttons.filter(function(b){return b[2]})[0][1],i&&i.value.trim())};
  d.showModal();if(i)i.select()}
var lists={tesira:[],layouts:[],canvas:[],active:null};
function selects(){var a=$('#layout'),b=$('#tesira');a.innerHTML=b.innerHTML='';
  if(!S.rev)add(a,'',tr('Neue Oberfläche'));lists.layouts.forEach(function(n){add(a,n,n+(n===lists.active?' ('+tr('aktiv')+')':''))});if(S.rev)add(a,'+','+ '+tr('Neue Oberfläche'));
  if(lists.canvas.length){var g=el('optgroup','',a);g.label=tr('Aus Canvas-Datei übernehmen');lists.canvas.forEach(function(n){add(g,'c:'+n,n)})}
  a.value=S.rev?S.name:'';
  if(!lists.tesira.length)add(b,'',tr('Keine Tesira-Datei'));lists.tesira.forEach(function(f){add(b,f.name,f.name+'.tmf')});
  if(S.tesira&&!lists.tesira.some(function(f){return f.name===S.tesira}))add(b,S.tesira,S.tesira+' ('+tr('fehlt')+')');b.value=S.tesira;
  function add(s,v,t){var o=el('option','',s,t);o.value=v}
  $('#show').textContent=S.rev&&S.name===lists.active?tr('Ansehen'):tr('Aktivieren')}
function refresh(cb){api('?list=1',null,function(err,d){if(err)toast(err);else lists=d;if(cb)cb();selects()})}
function loadTesira(name,cb){if(!name){setModules([]);if(cb)cb();return}
  api('?tesira='+encodeURIComponent(name),null,function(err,d){S.tesira=name;setModules(err?[]:d.modules);if(err)toast(err);if(cb)cb()})}
function reset(){S.pages=[{id:1,name:tr('Seite {0}',1),panels:[]}];S.page=1;S.sel=null;S.next=1;S.name='';S.rev='';S.suggest='';S.dirty=false;S.run=false;undo=[]}
function openNew(){reset();history.replaceState(null,'','editor.php');loadTesira(S.tesira||(lists.tesira[0]||{}).name,function(){selects();draw()})}
function openLayout(name){api('?layout='+encodeURIComponent(name),null,function(err,d){if(err){toast(err);selects();if(!app)openNew();return}
  reset();S.name=d.name;S.rev=d.rev;S.pages=d.layout.views.map(function(v){return{id:v.id,name:v.name,panels:v.panels||[]}});S.page=S.pages[0].id;
  S.pages.forEach(function(g){g.panels.forEach(function(p){S.next=Math.max(S.next,p.id+1)})});
  history.replaceState(null,'','editor.php?name='+encodeURIComponent(S.name));
  loadTesira(d.layout.tesira,function(){selects();draw()})})}
/** Oberfläche aus einer Canvas-Datei als neue Editor-Oberfläche öffnen; die Canvas-Datei bleibt, wie sie ist */
function openCanvas(name){api('?canvas='+encodeURIComponent(name),null,function(err,d){if(err){toast(err);selects();if(!app)openNew();return}
  var c=fromCanvas(d.layout),t=S.tesira;reset();S.pages=c.pages;S.page=S.pages[0].id;S.next=c.next;S.suggest=name+' '+tr('bearbeitet');S.dirty=true;
  history.replaceState(null,'','editor.php?canvas='+encodeURIComponent(name));
  loadTesira(t||(lists.tesira[0]||{}).name,function(){selects();draw();toast(tr('Aus „{0}“ übernommen. Beim Speichern entsteht eine neue Oberfläche.',name))})})}
/** Bei ungespeicherten Änderungen erst fragen */
function leave(go){if(!S.dirty){go();return}ask({text:tr('Die Änderungen sind noch nicht gespeichert.'),buttons:[[tr('Verwerfen'),'x'],[tr('Speichern'),'s',1]]},function(a){if(a==='x')go();else saveAll(go)})}
function saveAll(done,activate){if(!S.rev&&!S.name){ask({text:tr('Name der Oberfläche'),value:S.suggest||S.tesira||tr('Oberfläche'),buttons:[[tr('Speichern'),'s',1]]},function(a,n){send(n,'',done,activate)});return}
  if(!S.dirty&&!activate){if(done)done();return}send(S.name,S.rev,done,activate)}
function send(name,base,done,activate){var stamp=JSON.stringify(S.pages);
  api('',{name:name,base:base,layout:layout(true),activate:!!activate},function(err,d){
    if(err&&d.conflict){ask({text:err+' '+tr('Überschreiben? Die vorherige Fassung bleibt als Sicherung erhalten.'),buttons:[[tr('Anders benennen'),'n'],[tr('Überschreiben'),'o',1]]},function(a){
        if(a==='n')ask({text:tr('Name der Oberfläche'),value:name+' 2',buttons:[[tr('Speichern'),'s',1]]},function(b,n){send(n,'',done,activate)});
        else api('?layout='+encodeURIComponent(name),null,function(e,c){if(e)toast(e);else send(name,c.rev,done,activate)})});return}
    if(err){toast(err);return}
    S.name=d.name;S.rev=d.rev;S.dirty=stamp!==JSON.stringify(S.pages);history.replaceState(null,'','editor.php?name='+encodeURIComponent(S.name));toast(tr('Gespeichert'));
    refresh(function(){status();if(done)done()})})}
$('#save').onclick=function(){saveAll()};
$('#show').onclick=function(){if(S.name===lists.active&&!S.dirty){location.href='index.php';return}saveAll(function(){location.href='index.php'},true)};
$('#layout').onchange=function(){var v=this.value;selects();leave(function(){if(v==='+'||v==='')openNew();else if(v.slice(0,2)==='c:')openCanvas(v.slice(2));else openLayout(v)})};
$('#tesira').onchange=function(){if(!this.value)return;S.dirty=true;loadTesira(this.value,function(){selects();draw()})};
$('#upload').onclick=function(){$('#file').click()};
$('#file').onchange=function(){var f=this.files[0],me=this;if(!f)return;var fd=new FormData();fd.append('file',f);toast(tr('Lese {0} …',f.name));
  api('',fd,function(err,d){me.value='';if(err){toast(err);return}S.dirty=S.dirty||!!S.rev;
    refresh(function(){loadTesira(d.name,function(){selects();draw();toast(tr('{0} Module gelesen',MODS.length))})})})};
window.addEventListener('beforeunload',function(e){if(S.dirty&&S.pages.some(function(p){return p.panels.length})){e.preventDefault();e.returnValue=''}});
window.EDITOR={S:S,draw:draw,free:free,layout:layout};
refresh(function(){var n=document.body.dataset.name||(lists.layouts.indexOf(lists.active)>=0?lists.active:'');if(document.body.dataset.canvas)openCanvas(document.body.dataset.canvas);else if(n)openLayout(n);else openNew()});
})();
