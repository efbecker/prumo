/**
 * Comportamentos leves da área administrativa (sem dependências).
 * Nada de scripts inline: a CSP só permite arquivos de 'self'.
 */

// Exibe o valor dos controles deslizantes (latência, repetições).
document.querySelectorAll('input[type=range][data-output]').forEach((input) => {
  const out = document.getElementById(input.dataset.output);
  const suffix = input.dataset.suffix ?? (input.name === 'latency_seconds' ? ' s' : '');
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
  const status = box.parentElement.querySelector('[data-rec-status]');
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

// Admin > E-mail: porta sugerida pela segurança e teste de envio sem salvar.
const smtpForm = document.getElementById('smtp-form');
if (smtpForm) {
  const security = document.getElementById('smtp-security');
  const port = document.getElementById('smtp-port');
  const defaults = { starttls: '587', ssl: '465', none: '25' };
  security.addEventListener('change', () => {
    const wanted = defaults[security.value];
    if ([...port.options].some((o) => o.value === wanted)) port.value = wanted;
  });

  const btn = document.getElementById('smtp-test-btn');
  const result = document.getElementById('smtp-test-result');
  const transcript = document.getElementById('smtp-transcript');
  btn.addEventListener('click', async () => {
    const data = new FormData(smtpForm);
    data.delete('clear_password');
    btn.disabled = true;
    btn.textContent = 'Enviando…';
    result.hidden = true;
    transcript.hidden = true;
    try {
      const res = await fetch(btn.dataset.endpoint, {
        method: 'POST',
        body: data,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-CSRF-Token': data.get('_csrf') },
      });
      const json = await res.json().catch(() => ({ ok: false, message: 'Resposta inválida do servidor (HTTP ' + res.status + ').' }));
      result.className = 'flash ' + (json.ok ? 'flash--success' : 'flash--error');
      result.textContent = json.ok
        ? 'Enviado! ' + (json.message || '') + ' Confira a caixa de entrada (e o spam).'
        : 'Falhou: ' + (json.message || 'erro desconhecido');
      result.hidden = false;
      if (!json.ok && Array.isArray(json.transcript) && json.transcript.length) {
        transcript.textContent = json.transcript.join('\n');
        transcript.hidden = false;
      }
    } catch (err) {
      result.className = 'flash flash--error';
      result.textContent = 'Falhou: ' + err.message;
      result.hidden = false;
    } finally {
      btn.disabled = false;
      btn.textContent = 'Enviar e-mail de teste';
    }
  });
}
