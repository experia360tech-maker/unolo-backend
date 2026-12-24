<style>
#auditFilters{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;align-items:end}
#auditFilters label{margin:0;font-size:13px}
#auditFilters input,#auditFilters select{margin-top:6px;width:100%;min-width:0;display:block;border:1px solid #d2dfd9;background:white;color:inherit;border-radius:10px;font:inherit;height:44px;padding:0 10px}
#auditFilters label:first-child{grid-column:span 2}
#auditFilters .primary{height:44px;margin:0}
#auditFilters .split{gap:14px}
#auditRows{margin-top:18px;padding:0}
#auditRows .entry{grid-template-columns:minmax(0,1.15fr) minmax(0,1fr) 142px 95px;overflow-wrap:anywhere;font-size:14px}
#auditRows .entry strong{grid-column:auto}
#auditRows .entry span{display:block;font-size:13px;margin-top:4px}
#auditRows .entry .badge{justify-self:end}
#auditRows p{padding:22px;margin:0}
#auditDetail h3{margin:0}
#auditDetail dd{font-size:14px}
@media(max-width:900px){
#auditFilters{grid-template-columns:repeat(2,minmax(0,1fr));padding:14px;gap:10px}
#auditRows .entry{grid-template-columns:minmax(0,1fr) auto;gap:12px}
#auditRows .entry div:nth-child(2){grid-column:1;grid-row:2}
#auditRows .entry time{grid-row:2;grid-column:2;font-size:12px}
#auditRows .entry i{grid-row:1;grid-column:2}
}
</style>
<div id="audit" hidden>
<form id="auditFilters" class="panel">
<label>Search<input type="search" name="search" placeholder="Company, person or resource" maxlength="120"></label>
<label>Source<select name="source"><option value="">All sources</option><option value="company">Company API</option><option value="platform">Platform API</option><option value="access">Access history</option></select></label>
<label>Outcome<select name="outcome"><option value="">All outcomes</option><option value="success">Success</option><option value="failure">Failure</option></select></label>
<label>Event<select name="event" id="eventFilter"><option value="">All events</option></select></label>
<label>From (UTC)<input type="date" name="from"></label>
<label>To (UTC)<input type="date" name="to"></label>
<div class="split"><button class="link" type="reset">Reset</button><button class="primary">Apply</button></div>
</form>
<div id="auditRows" class="panel" aria-live="polite"></div>
<div class="pager"><span id="auditCount"></span><button id="auditPrev">Previous</button><button id="auditNext">Next</button></div>
<dialog id="auditDetail" aria-labelledby="auditTitle">
<div class="split"><h3 id="auditTitle"></h3><button id="auditClose">Close</button></div>
<dl id="auditFields"></dl>
</dialog>
</div>
