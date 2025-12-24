<?php
session_start();
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>PDF Splitter</title>
  <style>
    /* Minimal, functional styles */
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif; padding: 24px; }
    .container { max-width: 760px; margin: 0 auto; }
    .dropzone { border: 2px dashed #bbb; padding: 24px; text-align: center; cursor: pointer; }
    .dropzone.dragover { border-color: #333; background: #fafafa; }
    .hidden { display: none; }
    .files { margin-top: 16px; }
    .file-item { padding: 8px 0; display:flex; gap:8px; align-items:center; }
    button { padding: 8px 12px; cursor: pointer; }
    .error { color: #b00020; }
    .meta { color:#666; font-size:0.9em; }
  </style>
</head>
<body>
  <div class="container">
    <h1>PDF Splitter</h1>
    <p class="meta">Drop a PDF file below or click to select, then press "Upload & Split".</p>

    <div id="dropzone" class="dropzone" tabindex="0">
      <div id="dz-text">Drop PDF here, or click to select</div>
      <input id="file-input" class="hidden" type="file" accept="application/pdf" />
    </div>

    <div style="margin-top:12px; display:flex; gap:8px; align-items:center;">
      <span id="selected-name">No file selected</span>
      <button id="upload-btn" disabled>Upload & Split</button>
      <button id="clear-btn" class="hidden">Clear</button>
    </div>

    <div id="messages" style="margin-top:12px"></div>

    <div id="results" class="files" style="display:none">
      <h2>Generated files</h2>
      <div id="file-list"></div>
      <div id="token-info" class="meta"></div>
    </div>
  </div>

  <script>
    const dropzone = document.getElementById('dropzone');
    const fileInput = document.getElementById('file-input');
    const uploadBtn = document.getElementById('upload-btn');
    const clearBtn = document.getElementById('clear-btn');
    const selectedName = document.getElementById('selected-name');
    const messages = document.getElementById('messages');
    const results = document.getElementById('results');
    const fileList = document.getElementById('file-list');
    const tokenInfo = document.getElementById('token-info');

    let selectedFile = null;

    function showMessage(msg, isError=false) {
      messages.innerHTML = `<div class="${isError ? 'error' : ''}">${msg}</div>`;
    }

    function clearMessage() { messages.innerHTML = ''; }

    function setSelectedFile(file) {
      selectedFile = file;
      if (file) {
        selectedName.textContent = file.name + ' (' + Math.round(file.size/1024) + ' KB)';
        uploadBtn.disabled = false;
        clearBtn.classList.remove('hidden');
      } else {
        selectedName.textContent = 'No file selected';
        uploadBtn.disabled = true;
        clearBtn.classList.add('hidden');
      }
    }

    dropzone.addEventListener('click', () => fileInput.click());

    dropzone.addEventListener('dragover', (e) => { e.preventDefault(); dropzone.classList.add('dragover'); });
    dropzone.addEventListener('dragenter', (e) => { e.preventDefault(); dropzone.classList.add('dragover'); });
    dropzone.addEventListener('dragleave', (e) => { e.preventDefault(); dropzone.classList.remove('dragover'); });
    dropzone.addEventListener('drop', (e) => {
      e.preventDefault(); dropzone.classList.remove('dragover');
      const dt = e.dataTransfer;
      if (!dt || !dt.files || dt.files.length === 0) return;
      const f = dt.files[0];
      if (f.type !== 'application/pdf') { showMessage('Please drop a PDF file', true); return; }
      clearMessage();
      setSelectedFile(f);
    });

    fileInput.addEventListener('change', (e) => {
      const f = e.target.files[0];
      if (!f) return;
      if (f.type !== 'application/pdf') { showMessage('Please select a PDF file', true); return; }
      clearMessage();
      setSelectedFile(f);
    });

    clearBtn.addEventListener('click', () => { setSelectedFile(null); fileInput.value = ''; results.style.display = 'none'; fileList.innerHTML = ''; tokenInfo.textContent = ''; clearMessage(); });

    uploadBtn.addEventListener('click', async () => {
      if (!selectedFile) return;
      uploadBtn.disabled = true;
      uploadBtn.textContent = 'Uploading...';
      clearMessage();
      results.style.display = 'none';
      fileList.innerHTML = '';

      try {
        const fd = new FormData();
        fd.append('file', selectedFile);

        const resp = await fetch('api/split.php', { method: 'POST', body: fd });
        if (!resp.ok) {
          let text = await resp.text();
          try { const j = JSON.parse(text); showMessage(j.error || text, true); }
          catch (e) { showMessage('Upload failed: ' + resp.status + ' - ' + text, true); }
          return;
        }
        const json = await resp.json();
        if (json.error) { showMessage(json.error, true); return; }

        // show results
        results.style.display = '';
        if (Array.isArray(json.files) && json.files.length) {
          json.files.forEach(f => {
            const div = document.createElement('div');
            div.className = 'file-item';
            const a = document.createElement('a');
            a.href = f.url;
            a.textContent = f.name;
            a.target = '_blank';
            const btn = document.createElement('button');
            btn.textContent = 'Download';
            btn.addEventListener('click', (ev) => { ev.preventDefault(); window.open(f.url, '_blank'); });
            div.appendChild(a);
            div.appendChild(btn);
            fileList.appendChild(div);
          });
        } else {
          fileList.textContent = 'No files produced.';
        }

        tokenInfo.textContent = json.expires_at ? ('Expires: ' + new Date(json.expires_at * 1000).toLocaleString()) : '';

      } catch (err) {
        showMessage('An error occurred: ' + err.message, true);
      } finally {
        uploadBtn.disabled = false;
        uploadBtn.textContent = 'Upload & Split';
      }
    });

    // keyboard accessibility for dropzone
    dropzone.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') fileInput.click(); });

  </script>
</body>
</html>