/* Digipreneur QR Studio — no remote requests except authenticated same-site saves. */
(() => {
  'use strict';
  const $ = id => document.getElementById('dpqr-' + id);
  let current = null, qr = null, svg = '', logo = null, busy = false, timer, page = 1, total = 0, generation = 0;
  let logoRequest = 0;
  const status = (text, error = false) => { $('status').textContent = text; $('status').classList.toggle('dpqr-error', error); };
  const escape = s => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&apos;'}[c]));
  async function api(action, data = {}) {
    const response = await fetch(DPQR.ajax, {method:'POST', credentials:'same-origin', body:new URLSearchParams({action:'dpqr_' + action, nonce:DPQR.nonce, ...data})});
    let body; try { body = await response.json(); } catch { throw new Error('Session expired or the server returned an error. Refresh and try again.'); }
    if (!response.ok || !body.success) throw new Error(body.data?.message || 'Request failed. Refresh and try again.');
    return body.data;
  }
  const analytics = DPQRAnalytics(api);
  function setDownloads(enabled) { $('png').disabled = $('svg').disabled = !enabled; }
  function invalidate() {
    qr = null; svg = ''; setDownloads(false); $('canvas').hidden = true; $('placeholder').hidden = false;
    $('encoded').textContent = ''; if (current) status('Changes are not saved. Click Save changes.');
  }
  function render() {
    if (!current) return;
    qr = qrcodegen.QrCode.encodeText(current.encoded, qrcodegen.QrCode.Ecc.HIGH);
    const requested = Number($('size').value), n = qr.size + 8, scale = Math.max(1, Math.floor(requested / n)), width = n * scale;
    const caption = $('caption').value.trim();
    const centered = logo && $('logo-position').value === 'center';
    const footerLogo = logo && !centered;
    const logoWidth = footerLogo ? Math.max(1, Math.round(width * Math.min(.66, .66 * logo.width / logo.height))) : 0;
    const logoHeight = footerLogo ? Math.max(1, Math.round(logoWidth * logo.height / logo.width)) : 0;
    const gap = Math.round(width * .035), font = Math.max(12, Math.round(width * .025));
    const footer = (footerLogo ? logoHeight + gap * 2 : 0) + (caption ? font * 2 + gap : 0);
    const canvas = $('canvas'); canvas.width = width; canvas.height = width + footer;
    const ctx = canvas.getContext('2d'); ctx.fillStyle = '#fff'; ctx.fillRect(0,0,canvas.width,canvas.height); ctx.fillStyle = '#000';
    let path = '';
    for (let y=0; y<qr.size; y++) for (let x=0; x<qr.size; x++) if (qr.getModule(x,y)) {
      ctx.fillRect((x+4)*scale,(y+4)*scale,scale,scale); path += `M${x+4},${y+4}h1v1h-1z`;
    }
    function drawLogo(x, y, w, h) {
      ctx.drawImage(logo.image, x, y, w, h);
      return `<image x="${x}" y="${y}" width="${w}" height="${h}" href="${logo.data}"/>`;
    }
    let overlaySvg = '', y = width;
    if (centered) {
      // Use a small, module-aligned plate away from the finder patterns and quiet zone.
      const plateModules = 2 * Math.floor((qr.size * .16 - 1) / 2) + 1;
      const plate = plateModules * scale, inset = Math.max(1, Math.round(plate * .12));
      const edge = (width - plate) / 2, inner = plate - 2 * inset;
      const ratio = Math.min(inner / logo.width, inner / logo.height);
      const w = Math.max(1, Math.round(logo.width * ratio)), h = Math.max(1, Math.round(logo.height * ratio));
      ctx.fillStyle = '#fff';
      ctx.fillRect(edge, edge, plate, plate);
      overlaySvg += `<rect x="${edge}" y="${edge}" width="${plate}" height="${plate}" fill="#fff"/>`;
      overlaySvg += drawLogo((width - w) / 2, (width - h) / 2, w, h);
    }
    if (footerLogo) {
      y += gap;
      overlaySvg += drawLogo((width-logoWidth)/2, y, logoWidth, logoHeight);
      y += logoHeight + gap;
    }
    if (caption) {
      y += gap + font; ctx.font = `600 ${font}px Arial, sans-serif`; ctx.textAlign = 'center'; ctx.fillStyle = '#000';
      // Use the same fitted font in both formats so long captions remain inside the export.
      const fitted = Math.min(font, font * (width*.88) / Math.max(1,ctx.measureText(caption).width));
      ctx.font = `600 ${fitted}px Arial, sans-serif`; ctx.fillText(caption,width/2,y);
      overlaySvg += `<text x="${width/2}" y="${y}" text-anchor="middle" font-family="Arial,sans-serif" font-size="${fitted}" font-weight="600" fill="#000">${escape(caption)}</text>`;
    }
    svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${canvas.height}" viewBox="0 0 ${width} ${canvas.height}"><title>${escape(current.title || 'QR code')}</title><rect width="100%" height="100%" fill="#fff"/><path d="${path}" transform="scale(${scale})" fill="#000" shape-rendering="crispEdges"/>${overlaySvg}</svg>`;
    canvas.hidden = false; $('placeholder').hidden = true; $('encoded').textContent = current.encoded;
    setDownloads(true);
  }
  function updateFields() {
    $('mode').disabled = busy || !!current;
    $('slug').disabled = busy || !!current || $('mode').value === 'static';
    $('url').readOnly = (current?.mode || (busy && $('mode').value)) === 'static';
    $('save').textContent = current ? 'Save changes' : 'Generate & save';
    $('editor-title').textContent = current ? 'Edit ' + (current.title || current.slug) : 'Create a QR code';
    $('hint').textContent = current?.mode === 'dynamic' ? 'Change this URL and save. Your existing QR and shortlink stay the same.' : current ? 'Static QR destinations are permanent. Use New code for a different URL.' : 'Paste a complete URL to generate and save automatically.';
  }
  function load(item) {
    generation++; clearTimeout(timer); current = item; resetLogo();
    ['url','title','mode','slug','caption'].forEach(field => { $(field).value = item[field === 'url' ? 'destination' : field]; });
    updateFields(); render(); status(item.enabled || item.mode === 'static' ? 'Saved code loaded.' : 'This dynamic link is disabled. Re-enable it in the library.');
    $('url').focus(); window.scrollTo({top:0, behavior:'smooth'});
  }
  async function save(event) {
    if (event) event.preventDefault();
    clearTimeout(timer); if (busy || !$('form').reportValidity()) return;
    busy = true; $('save').disabled = true; $('new').disabled = true;
    const version = generation;
    const snapshot = {id:current?.id || 0,destination:$('url').value.trim(),mode:$('mode').value,slug:$('slug').value.trim(),title:$('title').value,caption:$('caption').value};
    updateFields();
    status('Saving and generating…');
    try {
      const saved = await api('save',snapshot);
      current = saved; $('slug').value = saved.slug; updateFields();
      if (version !== generation) { status('Code saved. Click Save changes to apply your latest edits to this code.'); await library(); return; }
      $('title').value = saved.title; $('caption').value = saved.caption; render();
      status(saved.mode === 'dynamic' ? 'Saved. The shortlink is ready; future destination edits keep this QR unchanged.' : 'Saved. This QR goes directly to the destination.');
      await library();
    } catch (error) { status(error.message,true); setDownloads(false); }
    finally { busy=false; updateFields(); $('save').disabled=false; $('new').disabled=false; }
  }
  function resetLogo() {
    logoRequest++; logo = null; $('logo').value = ''; $('logo-position').value = 'center';
  }
  function newCode() {
    generation++; clearTimeout(timer); current=null; $('form').reset(); resetLogo(); $('mode').value='dynamic';
    invalidate(); updateFields(); status(''); $('url').focus();
  }
  function dirty() { generation++; invalidate(); clearTimeout(timer); }
  $('url').addEventListener('input', () => {
    dirty();
    // A new URL generates after a short pause; editing a saved destination always requires Save.
    if (!current && !busy && $('url').validity.valid && /^https?:\/\//i.test($('url').value.trim())) timer=setTimeout(save,800);
  });
  ['title','slug','mode'].forEach(field => $(field).addEventListener('input', () => { dirty(); updateFields(); }));
  $('caption').addEventListener('input',dirty);
  $('form').addEventListener('submit',save); $('new').addEventListener('click',newCode);
  $('size').addEventListener('change',() => { if (qr) render(); });
  $('logo-position').addEventListener('change', () => { if (qr) render(); });
  $('logo').addEventListener('change', async () => {
    const request = ++logoRequest;
    logo = null; const file = $('logo').files[0];
    if (qr) render();
    if (!file) return;
    if (!['image/png','image/jpeg'].includes(file.type) || file.size > 1024*1024) { $('logo').value=''; status('Choose a PNG or JPEG up to 1 MB.',true); return; }
    try {
      const data = await new Promise((resolve,reject) => { const reader=new FileReader(); reader.onload=()=>resolve(reader.result); reader.onerror=reject; reader.readAsDataURL(file); });
      const image = await new Promise((resolve,reject) => { const im=new Image(); im.onload=()=>resolve(im); im.onerror=reject; im.src=data; });
      if (image.width > 5000 || image.height > 5000) throw new Error('Use a logo up to 5,000 pixels per side.');
      const ratio = Math.min(1, 1200 / Math.max(image.width, image.height));
      const raster=document.createElement('canvas'); raster.width=Math.max(1,Math.round(image.width*ratio)); raster.height=Math.max(1,Math.round(image.height*ratio));
      raster.getContext('2d').drawImage(image,0,0,raster.width,raster.height);
      const safeData=raster.toDataURL('image/png'); const clean=new Image(); clean.src=safeData; await clean.decode();
      if (request !== logoRequest) return;
      logo={image:clean,data:safeData,width:raster.width,height:raster.height}; if(qr)render();
      status('Logo added. It is included in downloads and stays on this device.');
    } catch(error) { if (request === logoRequest) { $('logo').value=''; status(error.message || 'Unable to read this logo.',true); } }
  });
  function download(blob,extension) {
    const url=URL.createObjectURL(blob), a=document.createElement('a'); a.href=url; a.download='digipreneur-qr-'+current.slug+'.'+extension; a.click(); setTimeout(()=>URL.revokeObjectURL(url),1000);
  }
  $('svg').addEventListener('click',()=>{ if(svg)download(new Blob([svg],{type:'image/svg+xml'}),'svg'); });
  $('png').addEventListener('click',()=>{ if(qr)$('canvas').toBlob(blob=>{if(blob)download(blob,'png');},'image/png'); });
  async function library() {
    const requestPage=page, search=$('search').value;
    try {
      const data=await api('library',{page:requestPage,search});
      if(requestPage!==page || search!==$('search').value)return;
      total=data.total; const tbody=$('library'); tbody.replaceChildren();
      if (!data.items.length) { const row=tbody.insertRow(); const cell=row.insertCell(); cell.colSpan=5; cell.textContent='No saved codes yet.'; }
      data.items.forEach(item=>{
        const row=tbody.insertRow(); let cell=row.insertCell(); const title=document.createElement('strong'); title.textContent=item.title || item.slug; cell.append(title,document.createElement('br'),document.createTextNode(item.destination));
        cell=row.insertCell(); cell.textContent=item.mode==='dynamic' ? (item.enabled?'Dynamic':'Dynamic · disabled') : 'Static';
        if(item.mode==='dynamic') { cell.append(document.createElement('br')); const a=document.createElement('a'); a.href=item.encoded; a.textContent=item.encoded; a.target='_blank'; a.rel='noopener noreferrer'; cell.append(a); }
        row.insertCell().textContent=item.mode==='dynamic'?item.visits.toLocaleString():'—'; row.insertCell().textContent=item.mode==='dynamic'?item.uniques.toLocaleString():'—';
        cell=row.insertCell(); const edit=document.createElement('button'); edit.className='button'; edit.textContent=item.mode==='dynamic'?'Edit / download':'Download / style'; edit.onclick=()=>{if(!busy)load(item);}; cell.append(edit);
        if(item.mode==='dynamic') {
          const stats=document.createElement('button'); stats.type='button'; stats.className='button'; stats.textContent='Stats';
          stats.onclick=()=>analytics.openCode(item.id); cell.append(' ',stats);
          const toggle=document.createElement('button'); toggle.className='button'; toggle.textContent=item.enabled?'Disable':'Enable';
          toggle.onclick=async()=>{ toggle.disabled=true; try{await api('toggle',{id:item.id,enabled:item.enabled?'0':'1'}); if(current?.id===item.id){current.enabled=!item.enabled;} await library();}catch(error){status(error.message,true);toggle.disabled=false;} }; cell.append(' ',toggle);
        }
      });
      $('page').textContent=`Page ${page} of ${Math.max(1,Math.ceil(total/25))} · ${total} codes`;
      $('prev').disabled=page<=1; $('next').disabled=page*25>=total;
    } catch(error) { status(error.message,true); }
  }
  let searchTimer;
  $('search').addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(()=>{page=1;library();},250);});
  $('prev').onclick=()=>{if(page>1){page--;library();}}; $('next').onclick=()=>{if(page*25<total){page++;library();}};
  updateFields(); library();
})();
