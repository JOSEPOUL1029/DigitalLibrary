(() => {
  const { id, token, user } = document.body.dataset;
  const $ = (s) => document.getElementById(s);
  const page = $('page'), leaf = $('leaf'), stage = $('stage');
  let pdf, current = 1, busy = false;

  async function draw(n) {
    const p = await pdf.getPage(n);
    const base = p.getViewport({ scale: 1 });
    const fit = Math.min((stage.clientWidth - 20) / base.width, (stage.clientHeight - 10) / base.height);
    const ratio = window.devicePixelRatio || 1;
    const view = p.getViewport({ scale: fit * ratio });
    const temp = document.createElement('canvas');
    temp.width = view.width; temp.height = view.height;
    const ctx = temp.getContext('2d');
    await p.render({ canvasContext: ctx, viewport: view }).promise;
    // alama ya maji: inaonyesha nani alikuwa anasoma
    ctx.font = `${16 * ratio}px sans-serif`;
    ctx.fillStyle = 'rgba(11,31,87,.13)';
    ctx.rotate(-0.5);
    for (let y = 0; y < temp.height * 1.6; y += 130 * ratio)
      for (let x = -temp.width; x < temp.width; x += 260 * ratio)
        ctx.fillText(`${user} - ElimuHub ${new Date().toLocaleDateString()}`, x, y);
    return temp;
  }

  function paint(canvas, source) {
    canvas.width = source.width; canvas.height = source.height;
    const ratio = window.devicePixelRatio || 1;
    canvas.style.width = source.width / ratio + 'px';
    canvas.style.height = source.height / ratio + 'px';
    canvas.getContext('2d').drawImage(source, 0, 0);
  }

  // ukurasa wa mwisho kwa dakika moja: kinawekwa alama ya kumalizika
  let closing;
  function watchEnd() {
    clearTimeout(closing);
    const end = current === pdf.numPages;
    $('done').hidden = !end;
    $('done').textContent = document.body.dataset.finished;
    if (end) closing = setTimeout(() => save(0, 1), 60000);
  }
  // muda wa malipo ukiisha kitabu kinajifunga
  setTimeout(() => location.replace('pay.php?id=' + id), Number(document.body.dataset.left) * 1000);

  function update() {
    watchEnd();
    $('count').textContent = `${document.body.dataset.page} ${current} / ${pdf.numPages}`;
    $('prev').disabled = current === 1;
    $('next').disabled = current === pdf.numPages;
  }

  async function go(step) {
    const n = current + step;
    if (!pdf || busy || n < 1 || n > pdf.numPages) return;
    busy = true;
    try {
      const next = await draw(n);
      const open = 'rotateY(0deg)', turned = 'rotateY(-105deg)';
      paint(leaf, step > 0 ? page : next);
      leaf.style.visibility = 'visible';
      if (step > 0) paint(page, next);
      await leaf.animate({ transform: step > 0 ? [open, turned] : [turned, open] }, { duration: 650, easing: 'ease-in-out' }).finished;
      if (step < 0) paint(page, next);
      leaf.style.visibility = 'hidden';
      current = n;
      update();
      save();
    } finally { busy = false; }
  }

  function save(seconds = 0, finished = 0) {
    const body = new FormData();
    Object.entries({ id, page: current, pages: pdf.numPages, seconds, finished }).forEach(([k, v]) => body.append(k, v));
    return fetch('api/progress.php', { method: 'POST', headers: { 'X-CSRF-Token': token }, body }).catch(() => {});
  }
  // muda unahesabiwa tu ukurasa ukiwa unaonekana
  setInterval(() => { if (pdf && !document.hidden && !document.body.classList.contains('hidden')) save(30); }, 30000);

  async function start() {
    const body = new FormData();
    body.append('id', id);
    const res = await fetch('api/read.php', { method: 'POST', headers: { 'X-CSRF-Token': token }, body });
    if (!res.ok) throw new Error();
    pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    pdf = await pdfjsLib.getDocument({ data: await res.arrayBuffer(), isEvalSupported: false }).promise;
    current = Math.min(Number(document.body.dataset.start) || 1, pdf.numPages);
    paint(page, await draw(current));
    $('msg').hidden = true;
    update();
    save();
  }
  start().catch(() => { $('msg').textContent = document.body.dataset.error; });

  $('next').onclick = () => go(1);
  $('prev').onclick = () => go(-1);
  let startX = 0;
  stage.addEventListener('pointerdown', (e) => { startX = e.clientX; });
  stage.addEventListener('pointerup', (e) => {
    const move = e.clientX - startX;
    if (Math.abs(move) > 40) go(move < 0 ? 1 : -1);
  });
  window.addEventListener('resize', async () => { if (pdf && !busy) paint(page, await draw(current)); });

  // Ulinzi
  const hide = () => document.body.classList.add('hidden');
  ['contextmenu', 'copy', 'cut', 'selectstart', 'dragstart'].forEach((t) => document.addEventListener(t, (e) => e.preventDefault()));
  document.addEventListener('keydown', (e) => {
    const key = e.key.toLowerCase();
    if (key === 'arrowright') go(1);
    if (key === 'arrowleft') go(-1);
    if (key === 'printscreen' || key === 'meta' || key === 'f12') hide();
    if ((e.ctrlKey || e.metaKey) && ['c', 'p', 's', 'u'].includes(key)) { e.preventDefault(); hide(); }
  });
  document.addEventListener('keyup', (e) => {
    if (e.key === 'PrintScreen') { hide(); navigator.clipboard?.writeText('').catch(() => {}); }
  });
  window.addEventListener('blur', hide);
  window.addEventListener('beforeprint', hide);
  document.addEventListener('visibilitychange', () => { if (document.hidden) hide(); });
  $('shield').onclick = () => document.body.classList.remove('hidden');
})();
