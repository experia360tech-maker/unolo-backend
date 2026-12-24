<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Super Admin · FieldSphere</title>
<style>
*{box-sizing:border-box}
[hidden]{display:none!important}
body{margin:0;background:white;color:#202124;font:16px/1.5 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;display:grid;grid-template-columns:1fr 1fr;min-height:100svh;padding:0}
main,aside{display:flex;flex-direction:column;padding:clamp(26px,4vw,72px)}
header,footer,.row,.brand,button,.tag{display:flex;align-items:center;gap:10px}
.brand{font-weight:720;font-size:23px;letter-spacing:-1px}
.brand svg{width:35px;color:#08755f}
body:not(.console) main>header,body:not(.console) main>footer{width:min(100%,396px);margin-inline:auto}
section{margin:auto;width:min(100%,396px);padding:64px 0}
.tag,small,aside footer{font:600 11px/1.5 ui-monospace,monospace;letter-spacing:1.6px;text-transform:uppercase}
.tag{color:#08755f}
.tag svg,footer svg,button svg{width:19px;height:19px;fill:none;stroke:currentColor;stroke-width:1.8;stroke-linejoin:round;stroke-linecap:round}
h1{font-size:clamp(36px,3.5vw,54px);letter-spacing:-.055em;line-height:1.1;margin:20px 0 12px;font-weight:650}
p,footer{color:#59706a}
p{margin:0 0 34px;font-size:15px}
label,dt{font-size:14px;font-weight:600;display:block;margin:20px 0 8px}
input,button{font:inherit}
input{width:100%;border:1px solid #cbd6d1;background:white;height:54px;padding:0 16px;border-radius:12px;color:inherit}
input::placeholder{color:#82918d}
:focus-visible{outline:3px solid #65bda5;outline-offset:3px}
.secret-field{position:relative;display:flex;align-items:center}
.secret-field input,#editor .secret-field input{padding-right:50px}
button{cursor:pointer;border:0;justify-content:center;color:inherit;background:none}
.secret-field .secret-toggle{position:absolute;right:2px;height:40px;width:40px;color:#52665f;border:0;background:transparent;padding:0;margin:0;border-radius:10px}
.secret-field .secret-toggle:hover{background:#edf6ec;color:#183a2f}
.primary{width:100%;margin-top:30px;height:55px;background:#202020;color:white;font-weight:600;border-radius:12px;gap:16px;transition:background .2s}
.primary:hover{background:#383838}
button:disabled{opacity:.45;cursor:not-allowed}
footer{font-size:13px}
[role=alert]:not(:empty){color:#a03623;background:#ffede5;padding:12px 16px;border-radius:10px;font-size:14px;margin-top:18px}
dl{margin:26px 0}
dt{color:#59706a;font-weight:500}
dd{margin:0;padding-bottom:14px;border-bottom:1px solid #d9e1dd;font-weight:600;overflow-wrap:anywhere}
h1{overflow-wrap:anywhere}
aside{order:-1;border-radius:0 32px 32px 0;background:radial-gradient(ellipse at 54% 54%,#166754,transparent 67%),#062f2c;color:#f8fff6;position:relative;overflow:hidden;isolation:isolate;justify-content:space-between;min-height:680px}
aside:before{content:"";position:absolute;inset:0;background:radial-gradient(#aff5cb55 .85px,transparent 1px) center/22px 22px;mask-image:linear-gradient(transparent,#000 40%,#000 80%,transparent);z-index:-2}
h2{font-weight:550;font-size:clamp(38px,4.1vw,74px);line-height:1.07;letter-spacing:-.05em;margin:0}
h2 span{color:#cafa75}
.map{position:absolute;width:100%;height:70%;top:22%;left:0;z-index:-1}
aside footer{justify-content:space-between;color:#c6e2d8;font-weight:400;font-size:10px}
small{color:#cafa75}
@media(max-width:850px){body{display:block;padding:0}aside{display:none}main{min-height:100svh;max-width:520px;margin:auto}section{width:100%}}
</style>
</head>
<body>
<main>
<header class="brand">
<svg viewBox="0 0 36 36" fill="currentColor" aria-hidden="true"><path d="M18 1 35 10 18 19 1 10ZM1 18l5-2.7 12 6.4 12-6.4 5 2.7-17 9zM1 26l5-2.7 12 6.4 12-6.4 5 2.7-17 9z"/></svg>
FieldSphere
</header>
<section>
<div class="tag"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2 3.5 5v6q0 7 8.5 11 8.5-4 8.5-11V5zM8 12l3 3 5-6"/></svg> Super Admin</div>
<form id="login" method="post">
<h1>Welcome back</h1>
<p>Sign in to your platform console.</p>
<label for="email">Email address</label>
<input type="email" id="email" autocomplete="username" placeholder="you@company.com" maxlength="255" required>
<label for="password">Password</label>
<x-platform-password id="password" autocomplete="current-password" placeholder="Enter your password" required />
<button class="primary" id="submit">Sign in <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M3 12h17m-7-7 7 7-7 7"/></svg></button>
</form>
@include('platform-layout')
@include('company-directory')
<dialog id="signOutDialog" aria-labelledby="signOutTitle">
    <h3 id="signOutTitle">Are you sure you want to sign out?</h3>
    <p>You’ll need to sign in again to access the Super Admin console.</p>
    <div style="display:flex;gap:12px;justify-content:flex-end">
        <button id="cancelLogout" autofocus>Cancel</button>
        <button id="confirmLogout" class="primary" style="width:auto;margin:0">Sign out</button>
    </div>
</dialog>
<div id="status" role="status"></div>
<div id="error" role="alert"></div>
<button id="retry" class="primary" hidden>Retry session check</button>
</section>
<footer><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg>Restricted to platform administrators</footer>
</main>
<aside aria-hidden="true">
<h2>Field operations.<br><span>One console.</span></h2>
<svg class="map" viewBox="0 0 640 540" fill="none">
<defs>
<linearGradient id="land" x2="1" y2="1"><stop stop-color="#65cca2"/><stop offset="1" stop-color="#0d695b"/></linearGradient>
<pattern id="grid" width="40" height="40" patternUnits="userSpaceOnUse"><path d="M40 0H0V40" stroke="#c5fbd1" opacity=".45"/></pattern>
<rect id="tile" x="-180" y="-180" width="360" height="360" rx="22"/>
<clipPath id="bounds"><use href="#tile"/></clipPath>
</defs>
@foreach ([370, 310, 250] as $y)
<g transform="matrix(.8 .45 -.8 .45 320 {{ $y }})">
<use href="#tile" y="6" x="6" fill="#073f39" stroke="#56b99d"/>
<use href="#tile" fill="{{ $y === 250 ? 'url(#land)' : '#105b50' }}" stroke="#a1f6bd" stroke-width="1.5"/>
<use href="#tile" fill="url(#grid)"/>
@if ($y === 250)
<g clip-path="url(#bounds)">
@for ($i = -20; $i < 22; $i++)
<path transform="translate(0 {{ $i * 12 }})" d="M-230 20Q-140 -125 -80 -28T60 12T220 42" stroke="#dbffd2" opacity=".52" stroke-width=".85"/>
@endfor
<path d="M-170 195C-170 90 60 130 20 10S100 -80 150 -200" stroke="#0a6558" stroke-width="23"/>
<path d="M-130 100H-40Q-20 100 -20 80V30Q-20 0 0 0H94Q120 0 120 -20V-95" stroke="#efff95" stroke-width="5" stroke-dasharray="9 6"/>
</g>
@endif
</g>
@endforeach
<g fill="#d5ff76" stroke="#0b5144" stroke-width="5"><circle cx="136" cy="236.5" r="10"/><circle cx="492" cy="261" r="10"/></g>
<ellipse cx="320" cy="250" rx="51" ry="26" stroke="#dfff8c"/><ellipse cx="320" cy="250" rx="32" ry="16" fill="#dfff8c" opacity=".5"/>
<path fill="#cefa72" fill-rule="evenodd" d="M320 249C296 217 259 178 259 145a61 61 0 1 1 122 0c0 33-37 72-61 104ZM320 121a24 24 0 1 0 0 48 24 24 0 1 0 0-48"/>
</svg>
<footer><small>✳ FieldSphere</small> Platform console</footer>
</aside>
<script type="module">
const el = id => document.getElementById(id);
const key = 'fieldsphere.platform.session';
let expiryTimer;
function revealSecret(button, visible) {
    const input = el(button.getAttribute('aria-controls'));
    input.type = visible ? 'text' : 'password';
    const action = visible ? 'Hide password' : 'Show password';
    button.setAttribute('aria-label', action);
    button.title = action;
    button.querySelector('.strike').setAttribute('visibility', visible ? 'visible' : 'hidden');
}
function maskSecrets(container) {
    container.querySelectorAll('.secret-toggle').forEach(button => revealSecret(button,false));
}
document.querySelectorAll('.secret-toggle').forEach(button => {
    button.onclick = () => revealSecret(button,el(button.getAttribute('aria-controls')).type === 'password');
});
document.addEventListener('reset', event => maskSecrets(event.target));

function signInScreen(message = '') {
    clearTimeout(expiryTimer);
    resetCompanies();
    el('signOutDialog').close();
    if (companyIdFromUrl()) history.replaceState(null, '', location.pathname+location.search);
    sessionStorage.removeItem(key);
    el('login').reset();

    el('login').hidden = false;
    el('profile').hidden = el('retry').hidden = true;
    for (const id of ['name','address','expires','status']) el(id).textContent = '';
    el('error').textContent = message;
}

async function api(action, token, body, method) {
    const response = await fetch('/api/v1/super-admin/' + action, {
        method: method ?? (action.endsWith('/status') ? 'PATCH' : body || action === 'logout' ? 'POST' : 'GET'),
        credentials: 'omit', cache: 'no-store', redirect: 'error',
        headers: {
            Accept: 'application/json', 'Content-Type': 'application/json',
            'ngrok-skip-browser-warning': 'true',
            ...(token ? {Authorization: 'Bearer ' + token} : {})
        },
        body: JSON.stringify(body)
    });
    if (action === 'system-health' && response.status === 503) {
        const data = await response.json();
        if (data.database?.connected === false) return data;
    }
    if (!response.ok) {
        if (method && [409,422].includes(response.status)) {
            const data = await response.json();
            throw new Error(data.errors ? Object.values(data.errors).flat().join(' ') : data.message);
        }
        throw response.status;
    }
    return response.json();
}

async function run(button, task) {
    button.disabled = true;
    el('error').textContent = '';
    el('status').textContent = 'Please wait…';
    try {
        await task();
    } catch (code) {
        if (code === 401 || code === 403) {
            signInScreen('Session unavailable. Please sign in again.');
        } else {
            el('error').textContent = code === 422 ? 'Check your Super Admin email and password.'
                : code === 429 ? 'Too many attempts. Try again in a minute.'
                : 'Could not reach the platform service. Please retry.';
        }
    } finally {
        button.disabled = false;
        el('status').textContent = '';
    }
}

function showProfile(user, expires) {
    const remaining = Date.parse(expires) - Date.now();
    if (!(remaining > 0)) return signInScreen('Session expired. Please sign in again.');
    el('login').hidden = el('retry').hidden = true;
    el('profile').hidden = false;
    document.body.classList.add('console');
    const id = companyIdFromUrl();
    navigate(id ? 'company' : 'dashboard',id);
    el('name').textContent = user.name;
    el('initials').textContent = user.name.split(' ').map(word => word[0]).join('').slice(0,2).toUpperCase();
    el('address').textContent = user.email;
    el('expires').textContent = new Date(expires).toLocaleString();
    clearTimeout(expiryTimer);
    expiryTimer = setTimeout(() => signInScreen('Session expired. Please sign in again.'), remaining);
}

el('login').onsubmit = event => {
    event.preventDefault();
    run(el('submit'), async () => {
        const {token, expires_at, user} = await api('login', null, {
            email: el('email').value.trim(), password: el('password').value, device_name: 'Platform console'
        });
        sessionStorage.setItem(key, JSON.stringify({token, expires_at}));
        el('password').value = '';
        maskSecrets(el('login'));
        showProfile(user, expires_at);
    });
};
el('logout').onclick = () => el('signOutDialog').showModal();
el('cancelLogout').onclick = () => el('signOutDialog').close();
el('confirmLogout').onclick = () => {
    el('signOutDialog').close();
    menu(false);
    run(el('logout'), async () => {
        const session = JSON.parse(sessionStorage.getItem(key));
        if (session) await api('logout', session.token);
        signInScreen();
    });
};
@include('company-directory-script')
@include('platform-script')
@include('platform-analytics-script')
@include('platform-support-script')
@include('platform-audit-script')
@include('platform-monitoring-script')
function restore() {
    resetCompanies();
    el('profile').hidden = true;
    if (!sessionStorage.getItem(key)) return signInScreen();
    el('login').hidden = true;
    el('retry').hidden = false;
    run(el('retry'), async () => {
        const { token, expires_at } = JSON.parse(sessionStorage.getItem(key));
        showProfile(await api('me', token), expires_at);
    });
}
el('retry').onclick = restore;
window.addEventListener('pageshow', event => { if (event.persisted) restore(); });
restore();
</script>
</body>
</html>
