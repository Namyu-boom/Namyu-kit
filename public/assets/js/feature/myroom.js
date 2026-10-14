(() => {
  const root=document.querySelector('#myroom');if(!root)return;
  const canvas=root.querySelector('.room-canvas'),editable=root.dataset.editable==='1';
  const key=()=>globalThis.crypto?.randomUUID?.()||`${Date.now()}-${Math.random()}`;
  let layout=JSON.parse(root.dataset.layout||'[]').map(row=>({...row,key:key()})),selected=null;
  const catalog=new Map(JSON.parse(root.dataset.furniture||'[]').map(row=>[Number(row.id),{...row,available:Math.max(0,Number(row.available))}]));
  for(const row of layout)if(!catalog.has(Number(row.itemId)))catalog.set(Number(row.itemId),{id:row.itemId,name:row.name,imagePath:row.imagePath,available:0});
  const clamp=value=>Math.max(0,Math.min(90,Number(value)||0));
  const state=root.querySelector('[data-room-state]'),input=root.querySelector('#room-layout-input');
  const sync=()=>{if(input)input.value=JSON.stringify(layout.map(({itemId,x,y})=>({itemId,x,y})));};
  const changed=()=>{sync();if(state)state.textContent='변경사항을 저장해 주세요.';};
  function selection(){const panel=root.querySelector('.room-selection');if(!panel)return;const row=layout.find(row=>row.key===selected);panel.hidden=!row;if(row){panel.querySelector('[data-selected-name]').textContent=row.name;panel.querySelector('[data-room-x]').value=row.x;panel.querySelector('[data-room-y]').value=row.y;}}
  function position(el,row){el.style.left=`${row.x}%`;el.style.top=`${row.y}%`;}
  function render(){
    canvas.replaceChildren();
    for(const row of layout){const el=document.createElement(editable?'button':'div');if(editable)el.type='button';el.className='room-furniture';el.dataset.key=row.key;el.classList.toggle('selected',row.key===selected);el.setAttribute('aria-label',row.name);position(el,row);
      if(row.imagePath){const image=document.createElement('img');image.src=row.imagePath;image.alt=row.name;el.append(image);}else el.textContent=row.name;
      if(editable){el.addEventListener('click',()=>{selected=row.key;canvas.querySelectorAll('.room-furniture').forEach(node=>node.classList.toggle('selected',node.dataset.key===selected));selection();});
        el.addEventListener('pointerdown',event=>{if(event.button!==0)return;selected=row.key;selection();el.setPointerCapture(event.pointerId);const rect=canvas.getBoundingClientRect(),start={x:event.clientX,y:event.clientY,rx:row.x,ry:row.y};
          const move=e=>{if(!rect.width||!rect.height)return;row.x=clamp(start.rx+(e.clientX-start.x)/rect.width*100);row.y=clamp(start.ry+(e.clientY-start.y)/rect.height*100);position(el,row);selection();changed();};
          const end=()=>{el.removeEventListener('pointermove',move);el.removeEventListener('pointerup',end);el.removeEventListener('pointercancel',end);};el.addEventListener('pointermove',move);el.addEventListener('pointerup',end);el.addEventListener('pointercancel',end);
        });el.addEventListener('keydown',event=>{const deltas={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]};if(!deltas[event.key])return;event.preventDefault();selected=row.key;row.x=clamp(row.x+deltas[event.key][0]);row.y=clamp(row.y+deltas[event.key][1]);position(el,row);selection();changed();});}
      canvas.append(el);
    }
    const list=root.querySelector('[data-furniture-list]');if(list){list.replaceChildren();for(const item of catalog.values()){const button=document.createElement('button');button.type='button';button.textContent=`${item.name} · 남은 수량 ${item.available}`;button.disabled=item.available<=0;button.addEventListener('click',()=>{if(item.available<=0||layout.length>=100)return;item.available--;const row={key:key(),itemId:Number(item.id),name:item.name,imagePath:item.imagePath,x:45,y:45};layout.push(row);selected=row.key;render();changed();});list.append(button);}if(!catalog.size){const empty=document.createElement('p');empty.textContent='보유한 가구가 없습니다.';list.append(empty);}}
    selection();sync();
  }
  if(editable){for(const axis of ['x','y'])root.querySelector(`[data-room-${axis}]`).addEventListener('change',event=>{const row=layout.find(row=>row.key===selected);if(!row)return;row[axis]=clamp(event.target.value);render();changed();});
    root.querySelector('[data-remove-furniture]').addEventListener('click',()=>{const row=layout.find(row=>row.key===selected);if(!row)return;catalog.get(Number(row.itemId)).available++;layout=layout.filter(item=>item!==row);selected=null;render();changed();});root.querySelector('.room-save').addEventListener('submit',sync);}
  render();
})();
