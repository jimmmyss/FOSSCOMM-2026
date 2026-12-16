<?php
require_once __DIR__ . '/../includes/db.php';
$config = require __DIR__ . '/../config.php';
$user = $_SESSION['admin_user'] ?? null;
if (!$user) {
    header('Location: /index.php?action=login');
    exit;
}
if (!in_array($user['role'] ?? '', ['admin', 'scanner'], true)) {
    http_response_code(403);
    exit('Access denied.');
}
$locations = $config['api']['allowed_locations'];
$days = $config['api']['event_days'];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#07111f">
    <title>Mobile Scanner — FOSSCOMM 2026</title>
    <script src="https://unpkg.com/html5-qrcode"></script>
    <style>
        :root{color-scheme:dark;--bg:#07111f;--card:#111e30;--line:#26374d;--muted:#9aabc0;--blue:#315cff;--green:#19c886;--red:#fb626e;--amber:#f6b847}
        *{box-sizing:border-box}body{margin:0;background:linear-gradient(160deg,#101e35,var(--bg) 42%);color:#f5f8ff;font:16px system-ui,-apple-system,"Segoe UI",sans-serif;min-height:100vh}
        .wrap{width:min(100%,680px);margin:auto;padding:env(safe-area-inset-top) 16px calc(24px + env(safe-area-inset-bottom))}
        header{display:flex;align-items:center;justify-content:space-between;padding:18px 0 14px}header a{color:#bac9dc;text-decoration:none;font-size:14px}
        h1{font-size:21px;margin:0}.sub{color:var(--muted);font-size:13px;margin-top:4px}.card{background:rgba(17,30,48,.94);border:1px solid var(--line);border-radius:20px;padding:18px;margin:12px 0;box-shadow:0 16px 40px #0003}
        label{display:block;color:#c3d0e0;font-size:13px;font-weight:650;margin:0 0 7px}select,button{font:inherit}select{width:100%;padding:13px 12px;border:1px solid var(--line);border-radius:12px;background:#091525;color:white;margin-bottom:14px;min-height:48px}
        .row{display:grid;grid-template-columns:1fr 1fr;gap:12px}.camera{overflow:hidden;border-radius:14px;background:#050a12;min-height:110px}.camera:empty{display:grid;place-items:center;color:var(--muted);padding:20px;text-align:center}
        button{border:0;border-radius:13px;min-height:50px;padding:12px 16px;font-weight:750;cursor:pointer}.primary{width:100%;background:var(--blue);color:white}.secondary{background:#1a2b42;color:white;border:1px solid var(--line)}button:disabled{opacity:.55}
        .status{display:flex;gap:12px;align-items:center}.dot{width:12px;height:12px;border-radius:50%;background:var(--amber);flex:none}.status-text{font-weight:750;font-size:17px}.hint{font-size:13px;color:var(--muted);margin-top:4px;line-height:1.5}
        .result{border-left:4px solid var(--green)}.result.error{border-color:var(--red)}.result.duplicate{border-color:var(--amber)}.result h2{font-size:20px;margin:0 0 12px}.details{display:grid;grid-template-columns:1fr 1fr;gap:12px}.detail{min-width:0}.detail span{display:block;color:var(--muted);font-size:11px;text-transform:uppercase;letter-spacing:.07em}.detail strong{display:block;margin-top:4px;overflow-wrap:anywhere;font-size:14px}
        .scan-layout{display:flex;flex-direction:column;gap:12px}.scan-layout .result{order:1;margin:0}.scan-layout .scanner-card{order:2;margin:0}.result-placeholder{min-height:92px;display:flex;align-items:center;gap:13px;border-left:4px solid var(--blue)}.placeholder-icon{width:42px;height:42px;border-radius:13px;background:#315cff22;color:#8da5ff;display:grid;place-items:center;font-size:21px;flex:none}.placeholder-title{font-weight:750}.placeholder-copy{color:var(--muted);font-size:13px;margin-top:4px}
        .recent-title{font-size:14px;margin:0 0 8px}.recent{padding:10px 0;border-top:1px solid var(--line);display:flex;justify-content:space-between;gap:10px;font-size:13px}.recent small{color:var(--muted)}.options{display:flex;justify-content:space-between;align-items:center;gap:10px}.options label{margin:0}.options input{width:20px;height:20px;accent-color:var(--blue)}
        @media(max-width:400px){.wrap{padding-left:12px;padding-right:12px}.card{padding:15px}.details{grid-template-columns:1fr 1fr}}
    </style>
</head>
<body>
<main class="wrap">
    <header><div><h1>FOSSCOMM Scanner</h1><div class="sub">Signed in as <?= htmlspecialchars($user['full_name'] ?? $user['username'], ENT_QUOTES, 'UTF-8') ?></div></div><a href="/index.php">Back to dashboard</a></header>
    <div class="scan-layout">
    <section id="result" class="card result-placeholder" aria-live="polite">
        <div class="placeholder-icon">✓</div><div><div class="placeholder-title">Ready for the next attendee</div><div class="placeholder-copy">After a scan, the attendee name and check-in result will appear here.</div></div>
    </section>
    <section class="card scanner-card">
        <div class="row">
            <div><label for="location">Station</label><select id="location"><?php foreach ($locations as $key => $label): ?><option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
            <div><label for="day">Event day</label><select id="day"><?php foreach ($days as $key => $label): ?><option value="<?= htmlspecialchars($key, ENT_QUOTES, 'UTF-8') ?>"<?= $key === 'day_2' ? ' selected' : '' ?>><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div>
        </div>
        <div id="reader" class="camera"></div>
        <p id="cameraHint" class="hint">Tap start and allow camera access. Point the camera at the ticket QR code.</p>
        <button id="startButton" class="primary" type="button">Start camera scanner</button>
    </section>
    <section class="card status" aria-live="polite"><span id="statusDot" class="dot"></span><div><div id="statusText" class="status-text">Ready to scan</div><div id="statusHint" class="hint">Scan feedback sounds can be enabled below.</div></div></section>
    </section>
    </div>
    <section class="card options"><div><label for="sound">Audio feedback</label><div class="hint">Sound on success, duplicate, or invalid ticket</div></div><input id="sound" type="checkbox" checked aria-label="Enable audio feedback"></section>
    <section class="card"><h2 class="recent-title">Recent scans this session</h2><div id="recent"><div class="hint">No tickets scanned yet.</div></div></section>
</main>
<script>
(() => {
    const $ = id => document.getElementById(id);
    const scanner = new Html5Qrcode('reader');
    let running = false, busy = false, lastCode = '', lastAt = 0;
    const setStatus = (text, hint, color = 'var(--amber)') => { $('statusText').textContent = text; $('statusHint').textContent = hint; $('statusDot').style.background = color; };
    function beep(kind) {
        if (!$('sound').checked) return;
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const sequence = kind === 'success' ? [[880, .12], [1175, .16]] : kind === 'duplicate' ? [[500, .22]] : [[260, .32]];
            let at = ctx.currentTime;
            sequence.forEach(([frequency, duration]) => {
                const oscillator = ctx.createOscillator(), gain = ctx.createGain();
                oscillator.frequency.value = frequency; oscillator.type = 'sine';
                gain.gain.setValueAtTime(.0001, at); gain.gain.exponentialRampToValueAtTime(.18, at + .015); gain.gain.exponentialRampToValueAtTime(.0001, at + duration);
                oscillator.connect(gain); gain.connect(ctx.destination); oscillator.start(at); oscillator.stop(at + duration); at += duration + .045;
            });
            setTimeout(() => ctx.close(), 900);
        } catch (_) { /* Audio may be unavailable or blocked by the browser. */ }
    }
    function showResult(kind, title, details) {
        const box = $('result'); box.className = `card result ${kind === 'success' ? '' : kind}`;
        box.replaceChildren(); const heading = document.createElement('h2'); heading.textContent = title; box.appendChild(heading);
        if (details) { const grid = document.createElement('div'); grid.className = 'details'; details.forEach(([label, value]) => { const item = document.createElement('div'), name = document.createElement('span'), val = document.createElement('strong'); item.className='detail'; name.textContent=label; val.textContent=value || '—'; item.append(name,val); grid.appendChild(item); }); box.appendChild(grid); }
    }
    function addRecent(code, label, kind) {
        const list = $('recent'); if (list.querySelector('.hint')) list.replaceChildren();
        const row = document.createElement('div'), left = document.createElement('strong'), right = document.createElement('small'); row.className='recent'; left.textContent=`${code} · ${label}`; right.textContent=new Date().toLocaleTimeString(); right.style.color=kind==='success'?'var(--green)':kind==='duplicate'?'var(--amber)':'var(--red)'; row.append(left,right); list.prepend(row);
        while (list.children.length > 8) list.lastElementChild.remove();
    }
    async function checkin(decoded) {
        const code = decoded.trim().toUpperCase(); if (busy || (code === lastCode && Date.now() - lastAt < 2500)) return;
        busy = true; lastCode = code; lastAt = Date.now(); setStatus('Checking ticket…', code, 'var(--blue)');
        try {
            const response = await fetch('/api/checkin.php', {method:'POST', headers:{'Content-Type':'application/json'}, credentials:'same-origin', body:JSON.stringify({guid:code, location:$('location').value, event_day:$('day').value, operator:<?= json_encode($user['full_name'] ?? $user['username']) ?>, device_info:navigator.userAgent})});
            const data = await response.json();
            if (response.ok && data.success) {
                const person=data.attendee||{}, info=data.scan_info||{}; setStatus('Check-in successful', data.message, 'var(--green)'); beep('success');
                showResult('success','✓ Ticket accepted', [['Attendee',person.full_name_latin||person.full_name_greek],['Ticket code',person.guid||code],['Ticket type',person.ticket_type],['Station / day',`${info.location||''} · ${info.event_day||''}`],['Total scans',person.total_scans],['First registration',person.first_time_checkin?'Yes':'No'],['Welcome email',person.schedule_email_sent?'Sent':'Not sent']]); addRecent(code,person.full_name_latin||person.full_name_greek||'Accepted','success');
            } else {
                const duplicate=response.status===409 || data.status==='ALREADY_SCANNED', kind=duplicate?'duplicate':'error'; setStatus(duplicate?'Already checked in':'Scan not accepted',data.message||'Check-in failed.',duplicate?'var(--amber)':'var(--red)'); beep(kind);
                showResult(kind,duplicate?'⚠ Already checked in':'✕ Check-in failed',[['Ticket code',data.guid||code],['Details',data.message||'Check-in failed'],['Previous scan',data.existing_timestamp||'—']]); addRecent(code,duplicate?'Already checked in':'Rejected',kind);
            }
        } catch (_) { setStatus('Connection error','Could not reach the check-in service. Check your connection.','var(--red)'); beep('error'); showResult('error','✕ Connection error',[['Ticket code',code],['Details','Check-in service could not be reached.']]); addRecent(code,'Connection error','error'); }
        finally { busy=false; }
    }
    $('startButton').addEventListener('click', async () => {
        if (running) { await scanner.stop(); running=false; $('startButton').textContent='Start camera scanner'; setStatus('Scanner paused','Tap start when you are ready.'); return; }
        try {
            await scanner.start({facingMode:'environment'}, {fps:12,qrbox:(w,h)=>({width:Math.min(w-32,320),height:Math.min(h-32,220)}), aspectRatio:1.333}, checkin, () => {});
            running=true; $('startButton').textContent='Stop camera scanner'; $('cameraHint').textContent='Camera active — hold the QR code inside the frame.'; setStatus('Camera ready','Waiting for a ticket QR code.','var(--green)');
        } catch (error) { setStatus('Camera unavailable',error?.message||'Allow camera access and use this page over HTTPS.','var(--red)'); showResult('error','Camera could not start',[['Help','Check browser camera permission and HTTPS connection.']]); }
    });
    window.addEventListener('pagehide',()=>{ if(running) scanner.stop().catch(()=>{}); });
})();
</script>
</body>
</html>