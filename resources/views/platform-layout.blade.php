<style>
.console{display:block;padding:0;background:#fff}
.console main{display:block;margin-left:232px;padding:88px 32px 40px;max-width:1600px}
#rail{position:fixed;inset:0 auto 0 0;width:232px;background:#f7fdf4;color:#202020;border:1px solid #c9e9dd;border-width:0 1px 1px 0;border-bottom-right-radius:28px;padding:12px 9px;display:flex;flex-direction:column;z-index:4;overflow:auto}
#rail .brand{padding:0 6px;margin-bottom:32px;color:#319a68;font-size:22px}
#rail .brand svg{color:#319a68}
#rail small{margin:0 16px 14px;color:#547566}
#rail button{color:#202020;justify-content:flex-start;gap:12px;font-size:15px;font-weight:450;width:100%;padding:10px 12px;border-radius:11px;margin:2px 0}
#rail button:hover{background:#e2f6dc}
#rail button[aria-current=page]{background:#baf6a3;color:#191919;font-weight:700}
#rail #logout{background:none;border-top:1px solid #c9e9dd;border-radius:0;margin-top:auto;height:60px}
#rail #logout:hover{background:#e2f6dc}
#topbar{position:fixed;top:0;left:232px;right:0;background:white;display:flex;align-items:center;padding:0 32px;height:60px;z-index:2;gap:14px}
#pageTitle{margin:0;font-size:32px;font-weight:550;letter-spacing:-.035em}
#identity{margin-left:0;position:relative}
#identity summary{display:flex;align-items:center;cursor:pointer;gap:10px;font-size:14px;font-weight:600}
#identity summary::-webkit-details-marker{display:none}
#identity summary:after{content:'⌄';font-size:18px}
#name{display:block;max-width:180px;text-overflow:ellipsis;overflow:hidden;white-space:nowrap}
#initials,.metric svg{display:grid;place-items:center;width:40px;height:40px;border-radius:50%;background:#e1f7d9;color:#185136}
#identity dl{position:absolute;right:0;top:38px;background:white;padding:0 20px 16px;border-radius:16px;box-shadow:0 12px 44px #062d2926;width:min(300px,90vw);overflow-wrap:anywhere}
#menu,#shade,#hideMenu{display:none}
#metrics,.panels{display:grid;gap:18px;grid-template-columns:repeat(3,minmax(0,1fr))}
.metric,.panel,#adminList{background:white;border:1px solid #dee8e4;border-radius:18px;overflow:hidden}
.metric{position:relative;text-align:left;padding:24px;display:block;font-size:15px;font-weight:550}
.metric svg{padding:10px;border-radius:13px;margin-bottom:18px}
.metric strong{display:block;font-size:42px;letter-spacing:-2px;line-height:1.25;margin-top:6px}
.metric:first-child{color:#202020;background:#effce8}
.metric:first-child svg{background:#baf6a3}
.metric:first-child:after{content:'';position:absolute;inset:0;background:repeating-radial-gradient(ellipse at 123% 120%,transparent 0 11px,#91ce7d55 12px,transparent 13px);mask-image:linear-gradient(100deg,transparent 42%,black)}
.metric:last-child svg{background:#fff1dd;color:#a25b18}
.panels{grid-template-columns:minmax(0,1.8fr) minmax(240px,1fr);margin-top:22px}
.panel{padding:22px}
.panel h3{font-size:18px;letter-spacing:-.5px;margin:0}
.link{color:#6453d9;font-size:14px;font-weight:600;padding:8px 0}
#recent .entry{grid-template-columns:minmax(0,1fr) auto;padding:17px 0}
#recent .entry strong{grid-column:auto}
#recent strong,#adminList strong{font-size:14px}
.ring{margin:26px auto;width:164px;height:164px;border-radius:50%;display:grid;place-items:center}
.ring div{display:grid;place-content:center;text-align:center;background:white;width:132px;height:132px;border-radius:50%;color:#56736b;font-size:13px}
.ring strong{font-size:34px;line-height:1.2;color:#15372f}
.legend{margin:12px 0;font-size:14px}
.legend span:before{content:'';display:inline-block;width:10px;height:10px;border-radius:50%;background:#12836b;margin-right:8px}
.legend:last-child span:before{background:#e6a452}
#accounts .split{margin-bottom:18px;gap:10px}
#addAdmin{margin:0;width:auto;padding:0 18px;height:46px;white-space:nowrap}
#adminList .entry{grid-template-columns:minmax(0,1.5fr) minmax(0,1fr) auto 20px;overflow-wrap:anywhere}
#adminList p{padding:24px;margin:0}
#adminList span{display:block;font-weight:400}
#editor input,#editor select{height:44px;width:100%;padding:0 12px;border-radius:10px;border:1px solid #cbd6d1;color:inherit;font:inherit;background:white}
#editor label{margin:12px 0 4px}
#editor #enabled{width:18px;height:18px;vertical-align:middle;accent-color:#08755f}
#editor p{margin:10px 0}
@media(max-width:1100px){
.console main{margin:0;padding-top:100px;max-width:none}
#topbar{left:0}
#rail{display:none}
#menu,#rail #hideMenu{display:flex;padding:6px;width:auto}
#rail #hideMenu{position:absolute;right:4px;top:10px}
.open #rail{display:flex}
.open #shade{display:block;position:fixed;inset:0;background:#06251f80;z-index:3}
}
@media(max-width:740px){
.console main{padding:88px 16px 28px}
#topbar{height:68px;gap:6px}
#pageTitle{font-size:26px}
#name{display:none}
#metrics,.panels{gap:10px;grid-template-columns:1fr 1fr}
.metric{padding:14px;font-size:13px}
.metric strong{font-size:32px}
.metric:first-child{grid-column:1/-1}
.metric svg{margin-bottom:8px}
.panels{grid-template-columns:1fr;margin-top:10px}
.panel{padding:16px}
#adminList .entry{grid-template-columns:1fr auto}
#adminList .entry strong{grid-column:1/-1}
#adminList em{display:none}
}
#rail #collapseRail{position:absolute;right:7px;top:11px;width:32px;padding:8px}
#refreshView{margin-left:auto;padding:9px;border-radius:10px}
#refreshView:hover{background:#f1f5ee}
#initials{width:31px;height:31px;background:#202020;color:white;font-size:12px}
#pageIntro{margin:16px 0 32px;color:#313131;max-width:840px;font-size:16px}
#pageHeading{gap:12px}
#pageHeading #addAdmin{height:40px;border-radius:15px;font-size:15px}
#profile .panel,#profile .metric{border-color:#e1e3e2}
#profile .metric{border-radius:16px}
#profile .metric:hover{border-color:#89c293}
#profile .link{color:#6552db}
#profile #exportDaily,#profile #series button[aria-pressed=true]{background:#202020}
#profile #periods{background:#f3f6f2}
#profile #periods button[aria-pressed=true]{background:#baf6a3;box-shadow:none}
@media(min-width:1101px){
.console main:has(#profile.compact){margin-left:70px}
.compact #rail{width:70px}
.compact #rail .brand{display:none}
.compact #rail #collapseRail{position:static;margin:0 auto 30px}
.compact #rail button:not(#collapseRail){font-size:0;gap:0;justify-content:center}
.compact #topbar{left:70px}
}
@media(max-width:1100px){#rail #collapseRail{display:none}}
@media(max-width:740px){
#pageIntro{font-size:14px;margin:12px 0 22px}
#topbar{padding:0 16px;height:58px}
#pageHeading #addAdmin{font-size:14px;padding:0 12px}
}
.account-dialog{width:min(94vw,466px);padding:26px;box-shadow:0 20px 75px #082e2630}
.account-dialog h3{margin:0;font-size:24px}
.account-dialog .dismiss{padding:0;width:34px;height:34px;background:#f4f6f5;border:none;border-radius:50%}
.account-dialog p,#editor #warning{font-size:14px;line-height:1.5;margin:14px 0 4px}
.account-dialog input{height:46px}
#accountFields{min-width:0;padding:0;margin:0;border:0}
#editor #enabledLabel{display:flex;align-items:center;gap:8px;margin:16px 0}
#editor #enabled{margin:0}
#resetAdminPassword{width:100%;justify-content:start;color:#174635;background:#f6fcf3;border-color:#d5e6d4;font-size:14px;padding:0 12px}
#resetAdminPassword:hover{background:#e7f9e0}
#resetAdminPassword svg:last-child{margin-left:auto}
#resetTarget{display:flex;align-items:center;gap:12px;background:#f4faf1;border:1px solid #d9ead5;border-radius:14px;padding:14px;margin:18px 0;overflow-wrap:anywhere}
#resetInitials{display:grid;place-items:center;flex:none;width:42px;height:42px;border-radius:50%;color:#174635;background:#bcf6ac}
#resetTarget span{display:block;color:#4e655c;font-size:14px}
.admin-actions{display:flex;gap:10px;margin-top:22px}
#backToAdmin{flex:none;white-space:nowrap}
#editor .admin-actions .primary{margin:0;flex:1;width:auto;min-width:0;height:44px;padding:0 8px}
@media(max-width:360px){.admin-actions{flex-direction:column-reverse}#editor .admin-actions .primary{flex:none}}
#adminNotice{background:#eefbe9;color:#174635;padding:12px 16px;border-radius:12px;margin-bottom:16px;overflow-wrap:anywhere}
@media(max-width:500px){.account-dialog{padding:18px}.account-dialog h3{font-size:21px}}
</style>
<div id="profile" hidden>
<div id="shade"></div>
<nav id="rail" aria-label="Main navigation">
<div class="brand"><svg viewBox="0 0 36 36" fill="currentColor" aria-hidden="true"><path d="M18 1 35 10 18 19 1 10ZM1 18l5-2.7 12 6.4 12-6.4 5 2.7-17 9zM1 26l5-2.7 12 6.4 12-6.4 5 2.7-17 9z"/></svg>FieldSphere</div>
<button id="hideMenu" aria-label="Close navigation">✕</button>
<button id="collapseRail" aria-expanded="true" aria-label="Collapse navigation"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M10 4v16"/></svg></button>
<button data-page="dashboard"><svg viewBox="0 0 24 24"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg>Dashboard</button>
<button data-page="directory"><svg viewBox="0 0 24 24"><path d="M2 21h20M4 21V3h11v18m0-13h5v13M8 7h3m-3 5h3m-3 5h3"/></svg>Companies</button>
<button data-page="accounts"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="4"/><path d="M2 21v-2q0-5 7-5t7 5v2m0-17a4 4 0 0 1 0 8m2 3q4 1 4 6"/></svg>Company admins</button>
<button data-page="workforce"><svg viewBox="0 0 24 24"><circle cx="9" cy="7" r="4"/><path d="M2 21v-2a7 6 0 0 1 14 0v2M16 4a4 4 0 0 1 0 7m2 3q4 1 4 7"/></svg>Employee Overview</button>
<button data-page="analytics"><svg viewBox="0 0 24 24"><path d="M3 3v18h18M8 16v-5m5 5V5m5 11V8"/></svg>Analytics</button>
<button data-page="support"><svg viewBox="0 0 24 24"><path d="M5 17H3V4h18v13H11l-6 4zM7 9h10M7 13h6"/></svg>Support management</button>
<button data-page="health"><svg viewBox="0 0 24 24"><path d="M2 12h5l3-9 4 18 3-9h5"/></svg>System Health</button>
<button data-page="audit"><svg viewBox="0 0 24 24"><path d="M3 11a9 9 0 1 1 2 7M3 5v6h6m3-4v6l4 2"/></svg>Activity &amp; audit logs</button>
<button id="logout" aria-label="Sign out" title="Sign out"><svg viewBox="0 0 24 24"><path d="M11 3H4v18h7m-1-9h12m-5-5 5 5-5 5"/></svg>Sign out</button>
</nav>
<div id="topbar">
<button id="menu" aria-label="Open navigation" aria-controls="rail" aria-expanded="false"><svg viewBox="0 0 24 24"><path d="M2 5h20M2 12h20M2 19h20"/></svg></button>
<button id="refreshView" aria-label="Refresh current page" title="Refresh current page"><svg viewBox="0 0 24 24"><path d="M20 10a8 8 0 1 0 0 5M20 4v6h-6"/></svg></button>
<details id="identity"><summary aria-label="My profile"><b id="initials"></b><span id="name"></span></summary>
<dl><dt>Super Admin</dt><dd id="address"></dd><dt>Session expires</dt><dd id="expires"></dd><dt><button id="changeOwnPassword" class="link">Change password</button></dt></dl></details>
</div>
<div class="split" id="pageHeading"><h1 id="pageTitle">Dashboard</h1><button class="primary" id="addAdmin" hidden>⊕ Add admin</button></div>
<p id="pageIntro"></p>
<div id="dashboard">
<div id="metrics">
<button class="metric" id="allCompanies">Total companies<strong id="totalCompanies"></strong></button>
<button class="metric" id="allAdmins">Company admins<strong id="totalAdmins"></strong></button>
<button class="metric" id="suspendedCompanies">Suspended companies<strong id="totalSuspended"></strong></button>
</div>
<div class="panels">
<div class="panel"><div class="split"><h3>Recent companies</h3><button class="link" id="viewAll">View all →</button></div><div id="recent"></div></div>
<div class="panel"><h3>Admin access</h3>
<div class="ring" id="ring"><div><strong id="percent"></strong>Enabled</div></div>
<div class="split legend"><span>Enabled</span><b id="enabledCount"></b></div>
<div class="split legend"><span>Disabled</span><b id="disabledCount"></b></div>
</div>
</div>
</div>
@include('platform-analytics')
@include('platform-support')
@include('platform-audit')
@include('platform-monitoring')
<div id="accounts" hidden>
<div class="split" id="adminScope" hidden><strong id="scope"></strong><button class="link" id="clearScope">All companies</button></div>
<p role="status" id="adminNotice" hidden></p>
<form id="adminFilters" class="tools">
<input type="search" id="adminSearch" aria-label="Search admins" placeholder="Name, email or company" maxlength="255">
<select id="adminState" aria-label="Admin status"><option value="">All statuses</option><option value="enabled">Enabled</option><option value="disabled">Disabled</option></select>
<button class="primary">Search</button>
</form>
<div class="listing">
<div class="columns"><span>Administrator</span><span>Company</span><span>Access</span><span>Actions</span></div>
<div id="adminList" aria-live="polite"></div>
<div class="pager"><span id="adminCount"></span><button id="adminPrev">Previous</button><button id="adminNext">Next</button></div></div>
</div>
<dialog id="passwordDialog" class="account-dialog" aria-labelledby="passwordTitle">
    <div class="split"><h3 id="passwordTitle">Change password</h3><button class="dismiss" id="cancelPassword" aria-label="Close">✕</button></div>
    <p>Changing your Super Admin password signs you out on all devices.</p>
    <form id="passwordForm" method="post">
        <input id="passwordUsername" autocomplete="username" type="text" hidden>
        <label for="currentSecret">Current password</label>
        <x-platform-password id="currentSecret" required maxlength="72" autocomplete="current-password" />
        <label for="nextSecret">New password</label>
        <x-platform-password id="nextSecret" required minlength="12" maxlength="72" autocomplete="new-password" placeholder="At least 12 characters" />
        <label for="repeatSecret">Confirm new password</label>
        <x-platform-password id="repeatSecret" required maxlength="72" autocomplete="new-password" />
        <div role="alert" id="passwordError"></div>
        <button id="submitPassword" class="primary">Change password and sign out</button>
    </form>
</dialog>
<dialog id="editor" class="account-dialog" aria-labelledby="editorTitle">
    <div class="split"><h3 id="editorTitle">Edit admin</h3><button class="dismiss" id="cancelAdmin" aria-label="Close">✕</button></div>
    <form id="adminForm" method="post">
        <fieldset id="accountFields">
            <label for="tenant">Company</label><select id="tenant" required></select>
            <label for="adminName">Full name</label><input id="adminName" required maxlength="160">
            <label for="adminEmail">Email address</label><input id="adminEmail" type="email" required maxlength="255" autocomplete="username">
            <label id="enabledLabel"><input id="enabled" type="checkbox"> Account enabled</label>
            <button type="button" id="resetAdminPassword">
                <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="10" width="16" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/></svg>
                Reset password
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
            </button>
        </fieldset>
        <div id="resetTarget" hidden>
            <b id="resetInitials"></b>
            <div><strong id="targetName"></strong><span id="targetEmail"></span><span id="targetCompany"></span></div>
        </div>
        <div id="adminSecrets">
            <label for="newPassword" id="passwordLabel">Password</label>
            <x-platform-password id="newPassword" minlength="12" maxlength="72" autocomplete="new-password" placeholder="At least 12 characters" />
            <label for="confirmation">Confirm password</label>
            <x-platform-password id="confirmation" maxlength="72" autocomplete="new-password" />
        </div>
        <p id="warning"></p><div role="alert" id="adminError"></div>
        <div class="admin-actions">
            <button type="button" id="backToAdmin" hidden>Back</button>
            <button class="primary" id="saveAdmin">Save admin</button>
        </div>
    </form>
</dialog>
</div>
