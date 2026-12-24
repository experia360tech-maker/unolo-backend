<style>
#supportFilters,#supportActions{display:flex;flex-wrap:wrap;align-items:end;gap:14px}
#support label{margin:0;font-size:14px;flex:1;min-width:140px}
#support :is(select,input,textarea){display:block;margin-top:6px;font:inherit;color:inherit;background:white;width:100%;border:1px solid #ccdcd5;border-radius:10px;padding:11px}
#support textarea{resize:vertical;min-height:100px;margin-bottom:14px;line-height:1.5}
#support .primary{width:auto;height:44px;margin:0;padding:0 20px}
#supportRows{margin-top:18px}
#supportRows .entry{grid-template-columns:minmax(0,2fr) minmax(0,1fr) 145px 116px 16px;overflow-wrap:anywhere}
#supportRows small,#support time,#supportMeta,#supportFeedback{font-size:13px;color:#546c64}
#supportRows small{display:block;margin-top:5px}
#support .badge{white-space:nowrap;justify-self:end}
#support .openTicket{background:#fff1d2;color:#865309}
#support .workingTicket{background:#e5efff;color:#28599b}
#supportRows p{padding:12px 22px}
#supportThread .panel{margin-top:12px}
#supportThread h2{font-size:21px;overflow-wrap:anywhere;margin:0 0 6px}
#supportMeta{overflow-wrap:anywhere}
#supportMessages{display:grid;gap:16px;max-height:45vh;overflow:auto;padding:4px}
#supportMessages article{border-radius:14px;background:#f2f5f5;padding:14px 18px;max-width:86%;justify-self:start;min-width:0}
#supportMessages .operator{background:#e7f8e3;justify-self:end}
#supportMessages header{display:flex;gap:12px;flex-wrap:wrap;align-items:center;font-size:13px}
#supportMessages p{white-space:pre-wrap;overflow-wrap:anywhere;line-height:1.5;margin:8px 0 0}
#supportActions{align-items:center}
#supportFeedback{margin-right:auto}
#supportCompose{border-top:1px solid #e2eae6;padding-top:18px;margin-top:18px}
@media(max-width:900px){
#supportRows .entry{grid-template-columns:minmax(0,1fr) auto}
#supportRows .badge{grid-row:1;grid-column:2}
#supportRows time{text-align:right}
#supportMessages article{max-width:96%}
#supportActions{gap:10px}
#supportFeedback{width:100%}
#support .primary{padding:0 14px}
}
</style>
<div id="support" hidden>
<div id="supportInbox">
<form class="panel" id="supportFilters">
<label>Status<select name="status"><option value="">All statuses</option><option value="open">Open</option><option value="in_progress">In progress</option><option value="resolved">Resolved</option></select></label>
<label>Company ID<input type="number" name="company_id" placeholder="All companies" min="1"></label>
<button type="reset" class="link">Reset</button><button class="primary">Apply</button>
</form>
<div class="listing" id="supportRows" aria-live="polite"></div>
<div class="pager"><span id="supportCount"></span><button id="supportPrev">Previous</button><button id="supportNext">Next</button></div>
</div>
<div id="supportThread" hidden>
<button class="link" id="supportBack">← Back to tickets</button>
<div class="panel">
<div class="split"><div><h2 id="supportSubject"></h2><div id="supportMeta"></div></div><div id="supportState"></div></div>
<div class="pager"><span id="supportHistory"></span><button id="supportOlder">Older</button><button id="supportNewer">Newer</button></div>
<div id="supportMessages" aria-label="Ticket messages" tabindex="0"></div>
<form id="supportCompose">
<label id="supportPrompt" for="supportText">Message</label>
<textarea id="supportText" required maxlength="5000" rows="3"></textarea>
<div id="supportActions"><span id="supportFeedback" role="status"></span>
<button class="link" value="resolve" id="supportResolve">Resolve ticket</button>
<button class="primary" value="reply" id="supportReply">Send reply</button>
<button class="primary" value="reopen" id="supportReopen">Reopen ticket</button></div>
</form>
</div>
</div>
</div>
