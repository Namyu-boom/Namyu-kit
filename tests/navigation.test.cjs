const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const {JSDOM}=require('../.review-tools/node_modules/jsdom');
const source=name=>fs.readFileSync(path.join(__dirname,'../public/assets/js/',name === 'form-confirm.js' ? 'feature/' + name : 'admin/' + name),'utf8');
const settle=()=>new Promise(resolve=>setTimeout(resolve,20));
const card=(id,parent,label)=>`<article data-menu-card data-menu-id="${id}"><input data-menu-id-input name="menu_id[]" value="${id}"><input data-parent-input name="parent_id[]" value="${parent}"><div class="menu-card-number"><span></span></div><div class="menu-card-fields"><input name="menu_label[]" value="${label}"><select data-destination><option value="/home">Home</option></select><select name="visibility[]"><option value="all">All</option></select><div class="template-choice"><select data-feature><option value=""></option><option value="board">Board</option></select><select data-template><option value=""></option><option value="board-list" data-feature="board" data-path="/home">Board list</option></select><input type="checkbox" data-apply><p data-template-help></p><a data-template-preview></a><div class="template-status"><span>Applied</span></div></div></div><button type="button" data-tree="up"></button><button type="button" data-tree="down"></button><button type="button" data-tree="indent"></button><button type="button" data-tree="outdent"></button><button type="button" data-clear-menu></button><button name="save_one" value="${id}"></button></article>`;
(async()=>{
  {
    const dom=new JSDOM('<form data-confirm="삭제할까요?"></form>',{runScripts:'outside-only'});let calls=0;
    dom.window.confirm=()=>{calls++;return false;};dom.window.eval(source('form-confirm.js'));
    const form=dom.window.document.querySelector('form'),event=new dom.window.Event('submit',{bubbles:true,cancelable:true});form.dispatchEvent(event);
    assert.equal(event.defaultPrevented,true);assert.equal(calls,1);
    dom.window.confirm=()=>true;const approved=new dom.window.Event('submit',{bubbles:true,cancelable:true});form.dispatchEvent(approved);assert.equal(approved.defaultPrevented,false);
    const dynamic=dom.window.document.createElement('form');dynamic.dataset.confirm='Confirm';dom.window.document.body.append(dynamic);dom.window.confirm=()=>false;
    const dynamicEvent=new dom.window.Event('submit',{bubbles:true,cancelable:true});dynamic.dispatchEvent(dynamicEvent);assert.equal(dynamicEvent.defaultPrevented,true);dom.window.close();
    const buttons=new JSDOM('<form><button type="submit">Resolve</button><button type="submit" data-confirm="Hide?">Hide</button></form>',{runScripts:'outside-only'});buttons.window.eval(source('form-confirm.js'));buttons.window.confirm=()=>false;
    const buttonForm=buttons.window.document.querySelector('form'),submitters=buttonForm.querySelectorAll('button');
    const plainSubmit=new buttons.window.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:submitters[0]});buttonForm.dispatchEvent(plainSubmit);assert.equal(plainSubmit.defaultPrevented,false);
    const destructiveSubmit=new buttons.window.SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:submitters[1]});buttonForm.dispatchEvent(destructiveSubmit);assert.equal(destructiveSubmit.defaultPrevented,true);buttons.window.close();
  }
  {
    const dom=new JSDOM('<div class="admin-global-groups"><details class="admin-nav-group"><summary tabindex="0">Design</summary></details><details class="admin-nav-group"><summary tabindex="0">Content</summary></details></div><nav class="admin-shared-side-nav"><details class="admin-nav-group" open><summary>Side</summary></details></nav><details class="admin-global-mobile"><summary>Menu</summary><div><details class="admin-nav-group has-active"><summary>Current</summary></details></div></details>',{runScripts:'outside-only'});
    dom.window.eval(source('admin-global-nav.js'));const groups=dom.window.document.querySelectorAll('.admin-global-groups details');
    groups[0].open=true;await settle();groups[1].open=true;await settle();assert.equal(groups[0].open,false);assert.equal(groups[1].open,true);
    dom.window.document.dispatchEvent(new dom.window.KeyboardEvent('keydown',{key:'Escape',bubbles:true}));assert.equal(groups[1].open,false);
    assert.equal(dom.window.document.querySelector('.admin-shared-side-nav details').open,true,'Side navigation must stay expanded');
    assert.equal(dom.window.document.querySelector('.admin-global-mobile .has-active').open,true);dom.window.close();
  }
  {
    const rows=['Alpha','Beta','Gamma','Delta'].map(name=>`<article><strong>${name}</strong><form><input type="hidden" name="csrf_token" value="token"><button>Delete</button></form></article>`).join('');
    const dom=new JSDOM(`<section class="board-detail-section"><div class="section-title"></div><div class="board-post-list">${rows}</div></section>`,{runScripts:'outside-only'});
    dom.window.eval(source('admin-list-filter.js'));const input=dom.window.document.querySelector('.admin-quick-filter input');assert.ok(input,'Hidden CSRF inputs must not disable list filtering');
    input.value='Beta';input.dispatchEvent(new dom.window.Event('input',{bubbles:true}));assert.equal(dom.window.document.querySelectorAll('article:not([hidden])').length,1);dom.window.close();
  }
  {
    const dom=new JSDOM(`<form class="menu-form"><div class="menu-admin-list">${card('parent','','Parent')}${card('child','parent','Child')}${card('sibling','parent','Sibling')}${card('other','','Other')}</div><button data-add-menu type="button">Add</button></form>`,{runScripts:'outside-only'});
    dom.window.eval(source('admin-menus.js'));const doc=dom.window.document;
    assert.equal(doc.querySelectorAll('.menu-tree-overview li').length,4);
    assert.equal(doc.querySelectorAll('.menu-template-details').length,4);
    assert.equal(doc.querySelector('.menu-template-details summary').textContent,'템플릿 연결');
    const child=doc.querySelector('[data-menu-id=child]');assert.equal(child.querySelector('[data-tree=up]').disabled,true);
    child.querySelector('[data-tree=outdent]').click();
    assert.deepEqual([...doc.querySelectorAll('[data-menu-card]')].map(el=>el.dataset.menuId),['parent','sibling','child','other']);
    assert.equal(child.querySelector('[data-parent-input]').value,'');
    const name=child.querySelector('[name="menu_label[]"]');name.value='Updated';name.dispatchEvent(new dom.window.Event('input',{bubbles:true}));assert.match(doc.querySelector('.menu-tree-overview').textContent,/Updated/);
    doc.querySelector('[data-add-menu]').click();assert.equal(doc.querySelectorAll('[data-menu-card]').length,5);assert.equal(doc.querySelector('[data-menu-card]:last-child .menu-template-details').open,true);dom.window.close();
  }
  console.log('Navigation tests passed: delegated confirmations, native dropdowns, Escape, expanded sidebar, menu overview, outdent order, cloning');
})().catch(error=>{console.error(error);process.exitCode=1;});
