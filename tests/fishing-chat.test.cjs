const assert = require('node:assert/strict'), fs = require('node:fs'), path = require('node:path');
const {JSDOM} = require('../.review-tools/node_modules/jsdom');
(async()=>{
    const dom=new JSDOM('<section data-chat data-spot="1"><div data-chat-log></div><div data-online></div><form data-chat-form action="/fishing/poll?spot=1"><input name="body"><button>Send</button></form></section>',{url:'http://localhost/fishing',runScripts:'outside-only',pretendToBeVisual:true});
    const {window}=dom;let poll, status=200, message=0, calls=0;
    window.setInterval=fn=>{poll=fn;return 1;};
    window.fetch=async(url,options)=>{calls++;return {status,ok:status===200,json:async()=>({messages:options?.method==='POST'?[]:Array.from({length:50},()=>({id:++message,name:'Member',body:'<script>unsafe</script>',time:'12:00'})),online:[]})};};
    window.eval(fs.readFileSync(path.join(__dirname,'../public/assets/js/feature/fishing-chat.js'),'utf8'));
    const settle=()=>new Promise(resolve=>setImmediate(resolve));
    for(let batch=0;batch<20;batch++){poll();await settle();}
    const log=window.document.querySelector('[data-chat-log]');
    assert.equal(message,1000);assert.equal(log.children.length,200,'Long polling accumulates unbounded DOM');
    assert.equal(log.querySelector('script'),null,'Message HTML executed');
    const form=window.document.querySelector('form'),input=form.querySelector('input');input.value='Keep failed draft';status=500;
    form.dispatchEvent(new window.Event('submit',{cancelable:true,bubbles:true}));await settle();
    assert.equal(input.value,'Keep failed draft','Failed send lost input');
    status=403;poll();await settle();const before=calls;poll();await settle();assert.equal(calls,before,'Revoked spot access continues polling');
    dom.window.close();console.log('Fishing chat tests passed: 1000 messages, 200 DOM limit, XSS text, failed-send preservation, revoked-access stop');
})().catch(error=>{console.error(error);process.exitCode=1;});
