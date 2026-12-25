document.querySelectorAll('.share-prepare').forEach(root=>{
 const comment=root.querySelector('[data-share-comment]'),preview=root.querySelector('[data-share-preview-comment]'),mode=root.querySelector('[data-share-mode]'),card=root.querySelector('[data-share-preview]');
 const update=()=>{preview.textContent=comment.value;card.classList.toggle('share-story',mode.value==='story');};
 comment.addEventListener('input',update);mode.addEventListener('change',update);
 root.querySelectorAll('[data-share-copy]').forEach(b=>b.addEventListener('click',()=>{comment.value=b.dataset.shareCopy;update();comment.focus();}));update();
});