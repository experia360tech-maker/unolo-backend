<style>
.console aside,.console main>footer,.console .tag,.console main>header{display:none}
.console section{width:100%;padding:0}
#logout,.tools button,.pager button,dialog button{width:auto;margin:0;height:44px;font-weight:600;border-radius:10px;padding:0 18px}
#logout{background:#cdfa77;color:#153c30}
#directory h2{font-size:36px;font-weight:650;margin:42px 0 22px}
.tools,.pager,.split{display:flex;gap:12px;align-items:center}
.tools input,.tools select,textarea{height:46px;border:1px solid #cedcd3;border-radius:10px;background:white;color:inherit;font:inherit;padding:0 12px;min-width:0}
.tools select{min-width:145px}
.tools{margin-bottom:20px}
.pager{font-size:14px;color:#536b64;margin:16px 0}
.pager span{margin-right:auto}
.pager button,dialog button{background:white;border:1px solid #d4e1da}
.split{justify-content:space-between}
#records{border-radius:18px;background:white;overflow:hidden;border:1px solid #dce6de}
#records p{padding:28px;margin:0}
.entry{display:grid;width:100%;grid-template-columns:1fr 130px 130px 130px 30px;align-items:center;padding:20px 24px;gap:12px;text-align:left;border-bottom:1px solid #edf1ed}
.entry:last-child{border:0}
.entry:hover{background:#f7fbf5}
.entry strong{display:flex;gap:16px;align-items:center;overflow-wrap:anywhere}
.entry b{background:#e5f4eb;color:#086754;min-width:44px;height:44px;display:grid;place-items:center;border-radius:14px}
.entry span,dialog p{font-size:14px;color:#58716b}
.entry em{font-size:22px;text-align:right}
.badge{border-radius:24px;padding:5px 12px;font-weight:600;font-style:normal;background:#e2f6e9;color:#136544;text-transform:capitalize;justify-self:start;font-size:13px}
.suspended{background:#fff0de;color:#994409}
dialog{border:0;border-radius:22px;color:inherit;width:min(92vw,520px);max-height:90svh;padding:28px;overflow-wrap:anywhere}
dialog::backdrop{background:#03251fb0}
dialog h3{margin:24px 0 4px;font-size:26px;letter-spacing:-.04em}
dialog p{margin:4px 0 14px}
dialog h4{margin:20px 0 8px;border-top:1px solid #dee9e3;padding-top:18px}
dialog .primary{width:100%;margin-top:12px}
dialog .danger{background:#a33624}
textarea{width:100%;height:78px;padding:10px}
@media(max-width:850px){
.tools{flex-wrap:wrap}.tools input{flex-basis:100%}.tools select{flex:1}
.entry{grid-template-columns:1fr auto;padding:16px;gap:8px}
.entry strong{grid-column:1/-1}.entry span:nth-child(3){display:none}.entry em{display:none}
.pager{gap:6px}.pager button{padding:0 10px}
}
.listing{border:1px solid #e0e2e1;border-radius:16px;overflow:hidden;background:#fff}
.listing #records,.listing #adminList{border:0;border-radius:0}
.listing .columns,.listing .entry{display:grid;align-items:center;gap:12px;padding:18px 16px;font-size:15px;border-bottom:1px solid #e3e5e4}
.listing .columns{font-size:14px;font-weight:600}
#directory .listing :is(.columns,.entry){grid-template-columns:minmax(155px,1fr) 11% 9% 16% 13% 62px}
#accounts .listing :is(.columns,.entry){grid-template-columns:minmax(0,1.5fr) minmax(0,1fr) 16% 62px}
.listing .entry strong{font-weight:450;text-decoration:underline;text-underline-offset:3px}
.listing .entry span{color:#242424}
.listing .entry em{font-style:normal;color:#6552db;text-align:center;font-weight:700;line-height:1}
.listing .pager{margin:0;padding:12px 16px;justify-content:end;gap:14px;color:#252525;flex-wrap:wrap}
.listing .pager span{margin-right:10px}
.listing .pager button{font-weight:550;height:32px;border-radius:10px;border:1px solid #e3e3e3;padding:0 12px;color:#6855d4}
.listing .pager button:hover:not(:disabled){background:#f5f2ff}
#directory .tools,#accounts .tools{margin-bottom:16px;gap:16px}
.tools input,.tools select,.tools button{height:40px;border-radius:15px;font-size:15px}
.tools input,.tools select{border-color:#ddd}
.tools input{max-width:350px;padding-left:38px;background:white url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23666' stroke-width='2.4'%3E%3Ccircle cx='10' cy='10' r='7'/%3E%3Cpath d='M15 15l6 6'/%3E%3C/svg%3E") no-repeat 13px center}
.tools select{width:min(30%,260px)}
@media(max-width:850px){
.listing .columns{display:none}
#directory .listing .entry,#accounts .listing .entry{grid-template-columns:minmax(0,1fr) auto;font-size:14px;gap:8px}
#directory .listing .entry strong{grid-column:1}
#directory .listing .entry .badge{grid-row:1;grid-column:2}
#directory .listing .entry .adminTotal{display:block;text-align:right}
#directory .listing .entry .accountTotal{display:block}
.accountTotal:after{content:' accounts'}
 .adminTotal:after{content:' admins'}
.accountTotal.single:after{content:' account'}
.adminTotal.single:after{content:' admin'}
#directory .listing .entry .badge{justify-self:end}
.listing .pager{justify-content:space-between;padding:12px;gap:6px;font-size:13px}
.listing .pager span{margin:0}
.tools input{max-width:none}
}
#company{overflow-wrap:anywhere}
#company .panels{grid-template-columns:minmax(0,1.4fr) minmax(0,1fr);align-items:start}
#company .panel{margin-bottom:18px}
#company p{margin:12px 0;color:#52625d;font-size:14px}
#company #admins p,#company #history p{padding:14px 0;margin:0;border-bottom:1px solid #edf1ed}
#company .danger{background:#a33624}
#company .primary{height:44px;margin-top:12px}
#company .split{gap:12px;flex-wrap:wrap}
#company #title{outline:none;font-size:32px;font-weight:550;letter-spacing:-.035em}
#company #backCompanies{margin-bottom:16px}
#company textarea{padding:12px;height:90px}
@media(max-width:850px){#company .panels{grid-template-columns:1fr}}
#registerCompany{width:auto;margin:0 0 16px auto;padding:0 18px;height:44px}
#registration label{display:block;margin:12px 0 0;font-size:14px}
#registration input,#registration select{width:100%;margin:5px 0 0;padding:0 12px;height:44px;border:1px solid #cbd6d1;border-radius:10px;background:white;color:inherit;font:inherit}
#registration .secret-field{margin-top:5px}
#registration .secret-field input{margin:0;padding-right:50px}
#registrationError,#company #removeCompany,.badge.deleted{color:#a33624}
#company #removeCompany{border:1px solid #e8bfb6;border-radius:12px;width:100%;min-height:44px;margin-top:12px;font-weight:600}
</style>
<div id="directory" hidden>

    <button id="registerCompany" class="primary">+ Register company</button>
    <dialog class="account-dialog" id="registration" aria-labelledby="registrationTitle">
        <div class="split"><h3 id="registrationTitle">Register company</h3><button type="button" class="dismiss" id="cancelRegistration" aria-label="Close">✕</button></div>
        <form id="registrationForm">
            <label>Company name<input name="company_name" required maxlength="160" autocomplete="organization"></label>
            <label>Company status<select name="status"><option value="active">Active</option><option value="suspended">Suspended</option></select></label>
            <label>First admin name<input name="admin_name" required maxlength="160" autocomplete="off"></label>
            <label>Admin email<input name="email" type="email" required maxlength="255" autocomplete="off"></label>
            <label for="registrationPassword">Password (12–72 characters)</label>
            <x-platform-password id="registrationPassword" name="password" required minlength="12" maxlength="72" autocomplete="new-password" />
            <label for="registrationConfirmation">Confirm password</label>
            <x-platform-password id="registrationConfirmation" name="password_confirmation" required maxlength="72" autocomplete="new-password" />
            <p id="registrationError" role="alert"></p>
            <button id="createCompany" class="primary">Create company and admin</button>
        </form>
    </dialog>
    <form class="tools" id="filters">
        <input id="query" type="search" aria-label="Company name or admin email" placeholder="Company name or admin email" maxlength="255">
        <select id="state" aria-label="Company status"><option value="">All except deleted</option><option value="active">Active</option><option value="suspended">Suspended</option><option value="deleted">Deleted</option></select>
        <button class="primary">Search</button>
    </form>
    <div class="listing">
    <div class="columns"><span>Company</span><span>Accounts</span><span>Admins</span><span>Registered</span><span>Status</span><span>Actions</span></div>
    <div id="records" aria-live="polite"></div>
    <div class="pager"><span id="count"></span><button id="prev">Previous</button><button id="next">Next</button></div></div>
</div>
<div id="company" hidden>
    <button class="link" id="backCompanies">← Back to companies</button>
    <div class="split"><h1 id="title" tabindex="-1"></h1><span id="badge"></span></div>
    <p id="registered"></p>
    <div class="panels" id="companyBody" hidden>
        <div>
            <div class="panel">
                <div class="split"><h3>Company admins</h3><button class="link" id="manage">Manage admins →</button></div>
                <div id="admins"></div>
            </div>
            <div class="panel">
                <h3>Recent access changes</h3>
                <div id="history"></div>
            </div>
        </div>
        <div class="panel">
            <h3>Company access</h3>
            <p id="effect"></p>
            <form id="change">
                <label for="reason">Reason for change</label>
                <textarea id="reason" required maxlength="300"></textarea>
                <button id="apply" class="primary"></button>
                <button id="removeCompany" type="submit">Delete company</button>
            </form>
            <p id="problem" role="alert"></p>
        </div>
    </div>
</div>
