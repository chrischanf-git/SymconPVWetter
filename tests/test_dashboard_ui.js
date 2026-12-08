'use strict';
const fs=require('fs');const path=require('path');const vm=require('vm');const assert=require('assert');
const html=fs.readFileSync(path.join(__dirname,'../DWDWeather/dashboard.html'),'utf8');
const match=html.match(/<script>\s*([\s\S]*?)<\/script>/);
assert(match,'dashboard JS missing');
// These two browser-only helpers are tested in the Playwright integration QA.
// This small VM unit test isolates the dashboard controller and its actions.
let controller=match[1];
assert(controller.includes("wrap.matches('.dwx-hours-canvas')") && controller.includes('dwd-zoom-reading-number') && controller.includes("wrap.querySelector(':scope > svg[viewBox]')") && controller.includes('const contentInsetX') && controller.includes('parentCSS.borderLeftWidth'),
  'v1.1.27: only hourly SVG zoomed, numeric values emphasized, fixed axis masks scroll padding');
assert(controller.includes('visibleZoomBounds()') && controller.includes('placeZoom(view)') && controller.includes('window.parent.document.addEventListener') && controller.includes('window.screen?.availHeight'),
  'zoom follows visible host viewport even in long embedded Symcon frames');
assert(controller.includes('DWD sticky Y scales v1.1.30') && controller.includes('DWDWeather 1.1.25') && controller.includes('dwd-zoom-svg-stretch') && controller.includes('function sizeZoom') && controller.includes('dwd-zoom-scroller[data-dwd-axis') && controller.includes('function nearestPoint') && controller.includes('dwd-zoom-reading'),
  'chart zoom and sticky scales must remain included in the shipped dashboard');
controller=controller.replace(/\/\* DWD sticky Y scales v1\.1\.30[\s\S]*?(?=\/\* DWDWeather 1\.1\.25)/,'');
controller=controller.replace(/\/\* DWDWeather 1\.1\.25[\s\S]*?(?=try\{applyDashboardData)/,'');
class Element {
 constructor(tag='div'){this.tagName=tag;this.children=[];this.textContent='';this.innerHTML='';this.dataset={};this.events={};this.attrs={};this.classes=new Set();if(tag==='template'){this.content={querySelector:()=>new Element('details')};}this.classList={add:x=>this.classes.add(x),remove:x=>this.classes.delete(x),contains:x=>this.classes.has(x)};}
 append(...nodes){this.children.push(...nodes)}
 appendChild(n){this.children.push(n)}
 replaceChildren(...nodes){this.children=[...nodes];this.innerHTML=''}
 querySelectorAll(){return []}
 querySelector(selector){
  const target=selector.startsWith('.')?selector.slice(1):selector;
  const walk=el=>{
   if((el.className||'').split(' ').includes(target))return el;
   for(const child of el.children||[]){const found=walk(child);if(found)return found;}
   return null;
  };
  return walk(this);
 }
 setAttribute(k,v){this.attrs[k]=v}
 addEventListener(k,fn){const old=this.events[k];this.events[k]=old?(...args)=>{old(...args);fn(...args)}:fn}
 click(){assert(this.events.click,'event handler missing');this.events.click()}
}
const dom=new Map();for(const id of ['dwm-root','dwm-location','dwm-stamp','dwm-quality','dwm-refresh','dwm-alert','dwm-overview','dwm-detail','dwm-back','dwm-detailtitle','dwm-tabs','dwm-content','dwm-initial','dwm-instance-theme'])dom.set(id,new Element(id));
const items=['week','hour','warnings','pv','reality','models'].map((key,i)=>({key,title:'Kachel '+(i+1),shortTitle:'K'+i,icon:'•',metric:'10',unit:'kWh',description:key,footer:'Test',html:key==='week'?'<section class="dwx"><div class="dwx-weekgrid">Original week</div></section>':'<div class="dwx">Original '+key+'</div>',spark:i===0?[1,4,2]:[]}));
const payload={appearance_css:'body{color:red}',configured:true,location:'Beispielstadt',updated:'28.11.2026 14:22 Uhr',quality:'Wetter bereit',items};
dom.get('dwm-initial').textContent=JSON.stringify(payload);
const invoked=[];
const context=vm.createContext({
 document:{getElementById:id=>dom.get(id),createElement:tag=>new Element(tag),createTextNode:text=>new Element('text'),createElementNS:(_,tag)=>new Element(tag)},
 requestAction:(ident,value)=>invoked.push([ident,value]),console,JSON,Math,Number,Array,String,setTimeout:()=>1,clearTimeout:()=>{},
});
vm.runInContext(controller,context);
assert.strictEqual(dom.get('dwm-overview').children.length,6,'six cards');
assert.strictEqual(dom.get('dwm-instance-theme').textContent,'body{color:red}','appearance CSS from initial payload');
assert(dom.get('dwm-overview').children[0].className.includes('dwm-week-feature'),'week as full-width featured day strip');
assert(dom.get('dwm-overview').children[0].children[0].innerHTML.includes('dwx-weekgrid'),'week card embeds actual single-tile renderer');
dom.get('dwm-overview').children[0].children[1].click();
assert(dom.get('dwm-detail').classes.has('active'),'week details button navigates');
dom.get('dwm-back').click();
assert.strictEqual(dom.get('dwm-location').textContent,'Beispielstadt','location variable');
dom.get('dwm-overview').children[3].click();
assert(dom.get('dwm-detail').classes.has('active'),'detail visible');
assert.strictEqual(dom.get('dwm-tabs').children.length,6,'six switch tabs');
assert.strictEqual(dom.get('dwm-tabs').children[4].textContent,'K4','PV-Ist before models in tabs');
assert(html.includes('id="dwm-detailtitle" hidden'),'redundant title hidden beside back button');
assert(dom.get('dwm-content').innerHTML.includes('Original pv'),'selected tile content');
vm.runInContext("choose('power')",context);assert.strictEqual(dom.get('dwm-detailtitle').textContent,'Kachel 4','old power view opens merged PV forecast');
// Simulate click on Today in the embedded 7-day tile, from any active view.
let prevented=0;
dom.get('dwm-root').events.click({
  target:{closest:selector=>selector==='[data-dwm-nav="hour"]'?{tagName:'A'}:null},
  preventDefault:()=>{prevented++}
});
assert.strictEqual(prevented,1,'click prevents default new-tab navigation in master tile');
assert.strictEqual(dom.get('dwm-detailtitle').textContent,'Kachel 2','today immediately switches to 24 hours');
assert(dom.get('dwm-content').innerHTML.includes('Original hour'),'24 hour details are shown');
let warningPrevented=0;
dom.get('dwm-root').events.click({target:{closest:selector=>selector.includes('dwd_view=warnings')?{tagName:'A'}:null},preventDefault:()=>{warningPrevented++},stopPropagation:()=>{},stopImmediatePropagation:()=>{}});
assert.strictEqual(warningPrevented,1,'warning link is intercepted inside the main dashboard');
assert.strictEqual(dom.get('dwm-detailtitle').textContent,'Kachel 3','warning link opens the internal warnings tile');
vm.runInContext("choose('hour')",context);

// Any future re-render uses delegated listener, not one bound to stale day nodes.
dom.get('dwm-root').events.click({target:{closest:()=>null},preventDefault:()=>{throw new Error('other day unexpectedly clickable')}});
assert.strictEqual(dom.get('dwm-detailtitle').textContent,'Kachel 2','other day does not navigate');
// The live message updates only marked numbers, without re-rendering the page.
const liveNode=new Element('span');liveNode.dataset.dwdLive='power_w';liveNode.dataset.dwdDigits='0';
dom.get('dwm-root').querySelectorAll=()=>[liveNode];
context.handleMessage({type:'pv_live',values:{power_w:3850}});
assert.strictEqual(liveNode.textContent,'3.850','power value patched with German number formatting');
assert(dom.get('dwm-detail').classes.has('active'),'live update keeps selected view');
const updated={...payload,location:'Andere Stadt',items:items.map(x=>({...x,html:x.html.replace('Original','Aktualisiert')}))};
updated.appearance_css='body{color:green}';
context.handleMessage(updated);
assert.strictEqual(dom.get('dwm-location').textContent,'Andere Stadt');
assert.strictEqual(dom.get('dwm-instance-theme').textContent,'body{color:green}','theme can change without reopening the instance');
assert(dom.get('dwm-content').innerHTML.includes('Aktualisiert hour'),'selected 24h view updated without closing');
// A live sensor update changes only the current temperature block, not the selected tab.
const markerStart='<!-- DWDW_OUTDOOR_BEGIN -->';
const markerEnd='<!-- DWDW_OUTDOOR_END -->';
const firstSensor=markerStart+'<details class="dwx-outdoor-live">alte Messung</details>'+markerEnd;
updated.items.find(x=>x.key==='hour').html='<section class="dwx">'+firstSensor+'Stundentabelle bleibt erhalten</section>';
context.handleMessage(updated);
let replaced=false;
dom.get('dwm-content').querySelector=()=>({open:true,replaceWith(next){replaced=true;assert.strictEqual(next.open,true,'popup stays open');}});
const secondSensor=markerStart+'<details class="dwx-outdoor-live">frische Sensorwerte</details>'+markerEnd;
context.handleMessage({type:'outdoor_temperature',fragment:secondSensor});
assert(replaced,'live sensor patch updates visible detail in place');
assert(updated.items.find(x=>x.key==='hour').html.includes('frische Sensorwerte'),'dashboard data updated for next selection');
assert(updated.items.find(x=>x.key==='hour').html.includes('Stundentabelle bleibt erhalten'),'weather data not rerendered by sensor tick');
assert(dom.get('dwm-detail').classes.has('active'),'selected tile stays open after sensor update');

dom.get('dwm-back').click();assert(!dom.get('dwm-detail').classes.has('active'),'back to overview');
dom.get('dwm-refresh').click();assert.deepStrictEqual(invoked,[['DashboardRefresh',true]],'secure SDK refresh action');
context.handleMessage({configured:false,location:'',items:[]});
assert.strictEqual(dom.get('dwm-overview').children.length,1,'unconfigured state');
console.log('Dashboard navigation, live updates and actions: PASS');
