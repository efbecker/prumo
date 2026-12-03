/**
 * Comportamentos leves da área administrativa (sem dependências).
 * Nada de scripts inline: a CSP só permite arquivos de 'self'.
 */

// Exibe o valor dos controles deslizantes (latência, repetições).
document.querySelectorAll('input[type=range][data-output]').forEach((input) => {
  const out = document.getElementById(input.dataset.output);
  const suffix = input.name === 'latency_seconds' ? ' s' : '';
  const sync = () => { if (out) out.textContent = input.value + suffix; };
  input.addEventListener('input', sync);
  sync();
});

// Envia o formulário assim que um arquivo é escolhido.
document.querySelectorAll('input[type=file][data-autosubmit]').forEach((input) => {
  input.addEventListener('change', () => { if (input.files.length) input.form.submit(); });
});

// Botão de impressão do relatório.
document.querySelectorAll('[data-action=print]').forEach((btn) => btn.addEventListener('click', () => window.print()));

// Gravação de comandos de voz com MediaRecorder (áudio fica privado no servidor).
const csrf = document.querySelector('meta[name=csrf-token]')?.content;
document.querySelectorAll('[data-recorder]').forEach((box) => {
  const start = box.querySelector('[data-rec-start]');
  const stop = box.querySelector('[data-rec-stop]');
  const status = box.querySelector('[data-rec-status]');
  if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') {
    start.hidden = true;
    return;
  }
  let recorder = null;
  let chunks = [];
  let timer = null;

  start.addEventListener('click', async () => {
    try {
      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      chunks = [];
      recorder = new MediaRecorder(stream);
      recorder.addEventListener('dataavailable', (e) => e.data.size && chunks.push(e.data));
      recorder.addEventListener('stop', async () => {
        stream.getTracks().forEach((t) => t.stop());
        clearTimeout(timer);
        const type = recorder.mimeType || 'audio/webm';
        const blob = new Blob(chunks, { type });
        const ext = type.includes('mp4') ? 'm4a' : type.includes('ogg') ? 'ogg' : 'webm';
        const form = new FormData();
        form.append('_csrf', csrf);
        form.append('target_key', box.dataset.target);
        form.append('media_type', 'audio');
        form.append('file', blob, 'gravacao.' + ext);
        status.textContent = 'Salvando…';
        try {
          const res = await fetch(box.dataset.endpoint, {
            method: 'POST', body: form, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-Token': csrf },
          });
          const data = await res.json().catch(() => ({}));
          if (!res.ok) throw new Error(data.error || 'Não foi possível salvar.');
          window.location.hash = box.dataset.target;
          window.location.reload();
        } catch (err) {
          status.textContent = err.message;
        }
      });
      recorder.start();
      start.hidden = true;
      stop.hidden = false;
      status.textContent = 'Gravando… (até 10 s)';
      timer = setTimeout(() => recorder?.state === 'recording' && recorder.stop(), 10000);
    } catch {
      status.textContent = 'Permita o uso do microfone para gravar.';
    }
  });

  stop.addEventListener('click', () => {
    if (recorder?.state === 'recording') recorder.stop();
    stop.hidden = true;
    start.hidden = false;
  });
});
