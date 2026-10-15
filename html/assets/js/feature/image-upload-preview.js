(() => {
  const previews=new Map();
  const clear=input=>{const previous=previews.get(input);if(!previous)return;previous.urls.forEach(url=>URL.revokeObjectURL(url));previous.container.remove();previews.delete(input);};
  document.addEventListener('change',event=>{
    const input=event.target;if(!(input instanceof HTMLInputElement)||input.type!=='file'||input.hidden||!input.accept.includes('image'))return;
    clear(input);const files=[...(input.files||[])];if(!files.length)return;
    const container=document.createElement('div');container.className='image-upload-previews';container.setAttribute('aria-label','선택한 이미지 미리보기');const urls=[];
    for(const file of files){if(!file.type.startsWith('image/'))continue;const figure=document.createElement('figure'),caption=document.createElement('figcaption');caption.textContent=file.name;
      if(file.size>5*1024*1024){caption.textContent+=' · 100MB 이하의 파일을 선택해 주세요.';}else{const url=URL.createObjectURL(file);urls.push(url);const image=document.createElement('img');image.src=url;image.alt=file.name;figure.append(image);}figure.append(caption);container.append(figure);
    }
    input.closest('label')?.after(container);if(!container.parentNode)input.after(container);previews.set(input,{urls,container});
  });
  document.addEventListener('reset',event=>{for(const input of previews.keys())if(input.form===event.target)clear(input);});
  window.addEventListener('pagehide',()=>{for(const input of previews.keys())clear(input);});
})();
